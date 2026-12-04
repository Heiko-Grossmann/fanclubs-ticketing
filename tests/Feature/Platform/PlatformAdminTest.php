<?php

use App\Enums\FanclubStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Mail\FanclubActivatedMail;
use App\Mail\FanclubRequestedMail;
use App\Mail\FanclubRequestRejectedMail;
use App\Models\AuditLog;
use App\Models\Fanclub;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->platformAdmin = User::factory()->platformAdmin()->withTwoFactor()->create();
});

it('accepts fanclub access requests and informs platform admins', function () {
    $this->post('/fanclub-anfragen', [
        'name' => 'Fanclub Südkurve',
        'slug' => 'suedkurve',
        'contact_first_name' => 'Petra',
        'contact_last_name' => 'Wolf',
        'contact_email' => 'Petra@Example.test',
    ])->assertRedirect('/fanclub-anfragen')->assertSessionHasNoErrors();

    $fanclub = Fanclub::sole();
    expect($fanclub->status)->toBe(FanclubStatus::Requested)
        ->and($fanclub->contact_email)->toBe('petra@example.test');

    Mail::assertQueued(FanclubRequestedMail::class, fn ($mail) => $mail->hasTo($this->platformAdmin->email));
    $this->get('/suedkurve')->assertNotFound();
});

it('shows only the confirmation after a fanclub request', function () {
    $this->followingRedirects()->post('/fanclub-anfragen', [
        'name' => 'Fanclub Südkurve', 'slug' => 'suedkurve',
        'contact_first_name' => 'Petra', 'contact_last_name' => 'Wolf', 'contact_email' => 'petra@example.test',
    ])->assertOk()
        ->assertSee('deine Anfrage ist eingegangen')
        ->assertSee('petra@example.test')
        ->assertDontSee('Anfrage senden');

    // a fresh visit shows the form again
    $this->get('/fanclub-anfragen')->assertSee('Anfrage senden')->assertDontSee('deine Anfrage ist eingegangen');
});

it('prefills contact data for signed-in users in the fanclub request form', function () {
    $user = User::factory()->create(['first_name' => 'Petra', 'last_name' => 'Wolf', 'email' => 'petra@example.test']);

    $this->actingAs($user)->get('/fanclub-anfragen')
        ->assertSee('value="Petra"', false)
        ->assertSee('value="Wolf"', false)
        ->assertSee('value="petra@example.test"', false);

    auth()->logout();
    $this->get('/fanclub-anfragen')->assertDontSee('value="Petra"', false);
});

it('rejects reserved and malformed slugs', function (string $slug) {
    $this->post('/fanclub-anfragen', [
        'name' => 'X', 'slug' => $slug,
        'contact_first_name' => 'A', 'contact_last_name' => 'B', 'contact_email' => 'a@example.test',
    ])->assertSessionHasErrors('slug');
})->with(['plattform', 'admin', 'Gross', 'mit leerzeichen', '-start', 'ab']);

it('approves a request: fanclub becomes active, contact becomes admin', function () {
    $fanclub = Fanclub::factory()->requested()->create();

    actingWithTwoFactor($this->platformAdmin)
        ->post("/plattform/fanclubs/{$fanclub->slug}/freischalten")
        ->assertRedirect();

    expect($fanclub->fresh()->status)->toBe(FanclubStatus::Active);

    $admin = User::where('email', $fanclub->contact_email)->sole();
    $membership = Membership::acrossFanclubs()->where('user_id', $admin->id)->sole();
    expect($membership->fanclub_id)->toBe($fanclub->id)
        ->and($membership->role)->toBe(MembershipRole::Admin)
        ->and($membership->status)->toBe(MembershipStatus::Active);

    expect(AuditLog::where('action', 'fanclub.approved')->exists())->toBeTrue();
    Mail::assertQueued(FanclubActivatedMail::class, fn ($mail) => $mail->hasTo($fanclub->contact_email));
});

it('creates a fanclub with its first admin', function () {
    actingWithTwoFactor($this->platformAdmin)->post('/plattform/fanclubs', [
        'name' => 'Fanclub Nord',
        'slug' => 'nord',
        'admin_first_name' => 'Frank',
        'admin_last_name' => 'Meier',
        'admin_email' => 'frank@example.test',
    ])->assertRedirect('/plattform')->assertSessionHasNoErrors();

    $fanclub = Fanclub::where('slug', 'nord')->sole();
    expect($fanclub->isActive())->toBeTrue();
    $this->get('/nord')->assertOk();

    $admin = User::where('email', 'frank@example.test')->sole();
    expect(Membership::acrossFanclubs()->where('user_id', $admin->id)->sole()->isActiveAdmin())->toBeTrue();
});

it('suspends and reactivates a fanclub', function () {
    $fanclub = Fanclub::factory()->create();

    actingWithTwoFactor($this->platformAdmin)->patch("/plattform/fanclubs/{$fanclub->slug}/status", ['status' => 'suspended']);
    expect($fanclub->fresh()->status)->toBe(FanclubStatus::Suspended);
    $this->get("/{$fanclub->slug}")->assertNotFound();

    actingWithTwoFactor($this->platformAdmin)->patch("/plattform/fanclubs/{$fanclub->slug}/status", ['status' => 'active']);
    expect($fanclub->fresh()->status)->toBe(FanclubStatus::Active);
});

it('deletes rejected access requests', function () {
    $fanclub = Fanclub::factory()->requested()->create();

    actingWithTwoFactor($this->platformAdmin)->delete("/plattform/fanclubs/{$fanclub->slug}")->assertRedirect();

    expect(Fanclub::count())->toBe(0);
});

it('sends the contact person a rejection mail with the reason', function () {
    $fanclub = Fanclub::factory()->requested()->create([
        'name' => 'Fanclub Abgelehnt',
        'contact_first_name' => 'Petra',
        'contact_email' => 'petra@example.test',
    ]);

    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$fanclub->slug}", ['reason' => '  Kein Fußball-Fanclub.  '])
        ->assertSessionHas('status', 'Anfrage „Fanclub Abgelehnt“ abgelehnt und gelöscht. Absage an petra@example.test gesendet.');

    Mail::assertQueued(FanclubRequestRejectedMail::class, function (FanclubRequestRejectedMail $mail) {
        $text = $mail->render();

        return $mail->hasTo('petra@example.test')
            && $mail->reason === 'Kein Fußball-Fanclub.'
            && str_contains($text, 'Hallo Petra')
            && str_contains($text, 'Begründung:')
            && str_contains($text, 'Kein Fußball-Fanclub.');
    });
    expect(AuditLog::where('action', 'fanclub.request_rejected')->sole()->data)
        ->toMatchArray(['name' => 'Fanclub Abgelehnt', 'reason' => 'Kein Fußball-Fanclub.']);
});

it('sends a rejection mail without reason section when no reason is given', function () {
    $fanclub = Fanclub::factory()->requested()->create(['contact_email' => 'petra@example.test']);

    actingWithTwoFactor($this->platformAdmin)->delete("/plattform/fanclubs/{$fanclub->slug}", ['reason' => ''])->assertRedirect();

    Mail::assertQueued(FanclubRequestRejectedMail::class, fn (FanclubRequestRejectedMail $mail) => $mail->reason === null
        && ! str_contains($mail->render(), 'Begründung:'));
});

it('asks for confirmation and offers a reason field before rejecting', function () {
    $fanclub = Fanclub::factory()->requested()->create(['name' => 'Fanclub Rückfrage', 'contact_email' => 'petra@example.test']);

    actingWithTwoFactor($this->platformAdmin)->get('/plattform')
        ->assertOk()
        ->assertSee('Absagegrund (optional, steht in der E-Mail)')
        ->assertSee('name="reason"', false)
        ->assertSee('data-confirm="Anfrage „Fanclub Rückfrage“ wirklich ablehnen?', false)
        ->assertSee('data-confirm-ok="Ablehnen"', false);
});

it('rejects overly long rejection reasons', function () {
    $fanclub = Fanclub::factory()->requested()->create();

    actingWithTwoFactor($this->platformAdmin)
        ->delete("/plattform/fanclubs/{$fanclub->slug}", ['reason' => str_repeat('x', 2001)])
        ->assertSessionHasErrors('reason');

    expect(Fanclub::count())->toBe(1);
    Mail::assertNothingQueued();
});

it('lists fanclubs with membership counts', function () {
    $fanclub = Fanclub::factory()->create(['name' => 'Fanclub Zählbar']);
    member($fanclub);
    member($fanclub, 'pending');

    actingWithTwoFactor($this->platformAdmin)->get('/plattform')
        ->assertOk()
        ->assertSee('Fanclub Zählbar')
        ->assertSee('2 Mitgliedschaften');
});

it('denies the platform area to fanclub admins', function () {
    $admin = fanclubAdmin(Fanclub::factory()->create());

    actingWithTwoFactor($admin)->get('/plattform')->assertForbidden();
});

it('requires 2FA for platform admins', function () {
    $this->actingAs($this->platformAdmin)->get('/plattform')->assertRedirect('/zwei-faktor/bestaetigen');
});

it('creates platform admins via console command', function () {
    $this->artisan('app:platform-admin', ['email' => 'Chef@Example.test', '--first-name' => 'Heike', '--last-name' => 'Chef'])
        ->assertSuccessful();

    expect(User::where('email', 'chef@example.test')->sole()->is_platform_admin)->toBeTrue();
});
