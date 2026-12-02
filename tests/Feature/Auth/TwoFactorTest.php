<?php

use App\Http\Controllers\Auth\TwoFactorController;
use App\Mail\TwoFactorFailuresMail;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->adminUrl = "/{$this->fanclub->slug}/admin";
});

it('sends admins without 2FA to the setup and enables it with a valid code', function () {
    $admin = User::factory()->create();
    Membership::factory()->for($this->fanclub)->for($admin)->admin()->create();

    $this->actingAs($admin)->get($this->adminUrl)->assertRedirect('/zwei-faktor/einrichten');
    $this->get('/zwei-faktor/einrichten')->assertOk()->assertSee('<svg', false);

    $secret = session('two_factor_setup_secret');
    $this->post('/zwei-faktor/einrichten', ['code' => '000000'])->assertSessionHasErrors('code');

    $code = (new Google2FA)->getCurrentOtp($secret);
    $this->post('/zwei-faktor/einrichten', ['code' => $code])->assertRedirect($this->adminUrl);

    $admin->refresh();
    expect($admin->hasTwoFactorEnabled())->toBeTrue()
        ->and($admin->getRawOriginal('two_factor_secret'))->not->toBe($secret);

    $this->get($this->adminUrl)->assertOk();
});

it('asks for the TOTP code once per session', function () {
    $secret = (new Google2FA)->generateSecretKey(32);
    $admin = User::factory()->withTwoFactor($secret)->create();
    Membership::factory()->for($this->fanclub)->for($admin)->admin()->create();

    $this->actingAs($admin)->get($this->adminUrl)->assertRedirect('/zwei-faktor/bestaetigen');

    $this->post('/zwei-faktor/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/zwei-faktor/bestaetigen', ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertRedirect($this->adminUrl);

    $this->get($this->adminUrl)->assertOk();
});

it('rejects a replayed TOTP code', function () {
    $secret = (new Google2FA)->generateSecretKey(32);
    $admin = User::factory()->withTwoFactor($secret)->create();
    Membership::factory()->for($this->fanclub)->for($admin)->admin()->create();
    $code = (new Google2FA)->getCurrentOtp($secret);

    $this->actingAs($admin)->post('/zwei-faktor/bestaetigen', ['code' => $code])->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs($admin)->post('/zwei-faktor/bestaetigen', ['code' => $code])->assertSessionHasErrors('code');
});

it('limits wrong TOTP codes per hour and warns the user once', function () {
    Mail::fake();
    $secret = (new Google2FA)->generateSecretKey(32);
    $admin = User::factory()->withTwoFactor($secret)->create();
    Membership::factory()->for($this->fanclub)->for($admin)->admin()->create();
    $this->actingAs($admin);

    $wrong = function (int $times) {
        for ($i = 0; $i < $times; $i++) {
            $this->post('/zwei-faktor/bestaetigen', ['code' => '000000'])->assertSessionHasErrors('code');
        }
    };

    $wrong(5);
    $this->travel(2)->minutes();
    $wrong(4);
    Mail::assertNothingQueued();

    $this->travel(2)->minutes();
    $wrong(1);
    Mail::assertQueued(TwoFactorFailuresMail::class, fn ($m) => $m->hasTo($admin->email)
        && $m->failures === TwoFactorController::NOTIFY_AFTER_FAILURES
        && str_contains($m->render(), 'E-Mail-Postfach'));

    // the per-minute limit alone would allow more; the hourly one stops at 20
    for ($i = 0; $i < 4; $i++) {
        $this->travel(2)->minutes();
        $wrong(TwoFactorController::MAX_PER_MINUTE);
    }
    $this->travel(2)->minutes();
    $this->post('/zwei-faktor/bestaetigen', ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toContain('Minuten');

    Mail::assertQueuedCount(1);

    // after the hour the correct code works and resets the counters
    $this->travel(61)->minutes();
    $this->post('/zwei-faktor/bestaetigen', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
    expect(RateLimiter::attempts('two-factor:hour:'.$admin->id))->toBe(0);
});

it('applies the TOTP limits to the setup as well', function () {
    $admin = User::factory()->create();
    Membership::factory()->for($this->fanclub)->for($admin)->admin()->create();
    RateLimiter::increment('two-factor:hour:'.$admin->id, 3600, TwoFactorController::MAX_PER_HOUR);

    $this->actingAs($admin)->get('/zwei-faktor/einrichten');
    $code = (new Google2FA)->getCurrentOtp(session('two_factor_setup_secret'));

    $this->post('/zwei-faktor/einrichten', ['code' => $code])->assertSessionHasErrors('code');
    expect($admin->fresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('does not require 2FA for the member area', function () {
    $user = member($this->fanclub);

    $this->actingAs($user)->get("/{$this->fanclub->slug}")->assertOk();
});

it('resets 2FA via console command', function () {
    $admin = User::factory()->withTwoFactor()->create();

    $this->artisan('app:reset-two-factor', ['email' => $admin->email])->assertSuccessful();

    expect($admin->fresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('names the authenticator entry with the environment outside production', function () {
    expect(TwoFactorController::issuer())->toBe(config('app.name').' (testing)');

    app()->detectEnvironment(fn () => 'production');
    expect(TwoFactorController::issuer())->toBe(config('app.name'));
});

it('shows platform admins without membership a hint instead of the access request', function () {
    $platformAdmin = User::factory()->platformAdmin()->create();

    $this->actingAs($platformAdmin)->get("/{$this->fanclub->slug}")
        ->assertOk()->assertSee('Du bist als Plattform-Admin angemeldet')->assertDontSee('Zugang anfragen');

    $this->actingAs($platformAdmin)->post("/{$this->fanclub->slug}/mitgliedschaft")->assertRedirect("/{$this->fanclub->slug}");
    expect(Membership::acrossFanclubs()->where('user_id', $platformAdmin->id)->exists())->toBeFalse();
});
