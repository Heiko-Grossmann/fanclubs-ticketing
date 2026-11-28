<?php

use App\Mail\LoginCodeMail;
use App\Models\Fanclub;
use App\Models\LoginCode;
use App\Models\User;
use App\Services\LoginCodeService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->fanclub = Fanclub::factory()->create();
    $this->loginUrl = "/{$this->fanclub->slug}/anmelden";
    $this->codeUrl = "/{$this->fanclub->slug}/anmelden/code";
});

it('sends a 6-digit code and stores only its hash', function () {
    $user = member($this->fanclub);

    $this->post($this->loginUrl, ['email' => strtoupper($user->email)])
        ->assertRedirect($this->codeUrl);

    Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail) => $mail->hasTo($user->email)
        && preg_match('/^\d{6}$/', $mail->code) === 1);

    $stored = LoginCode::sole();
    $code = Mail::sent(LoginCodeMail::class)->first()->code;
    expect($stored->email)->toBe($user->email)
        ->and($stored->code_hash)->toHaveLength(64)
        ->and($stored->code_hash)->not->toContain($code);
});

it('logs in a member with the correct code and remembers the device for 30 days', function () {
    $user = member($this->fanclub);
    $code = requestLoginCode($this->loginUrl, $user->email);

    $response = $this->post($this->codeUrl, ['code' => $code, 'remember' => '1'])
        ->assertRedirect("/{$this->fanclub->slug}");

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();

    $recaller = collect($response->headers->getCookies())
        ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
    expect($recaller)->not->toBeNull()
        ->and($recaller->getExpiresTime())->toBeGreaterThan(now()->addDays(29)->getTimestamp())
        ->and($recaller->getExpiresTime())->toBeLessThan(now()->addDays(31)->getTimestamp());
});

it('does not remember the device when not requested', function () {
    $user = member($this->fanclub);
    $code = requestLoginCode($this->loginUrl, $user->email);

    $response = $this->post($this->codeUrl, ['code' => $code]);

    $this->assertAuthenticatedAs($user);
    expect(collect($response->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web_')))->toBeFalse();
});

it('blocks the code after 5 wrong attempts', function () {
    $user = member($this->fanclub);
    $code = requestLoginCode($this->loginUrl, $user->email);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, LoginCodeService::MAX_ATTEMPTS) as $attempt) {
        $this->post($this->codeUrl, ['code' => $wrong])->assertSessionHasErrors('code');
    }

    $this->post($this->codeUrl, ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('rejects expired codes', function () {
    $user = member($this->fanclub);
    $code = requestLoginCode($this->loginUrl, $user->email);

    $this->travel(LoginCodeService::TTL_MINUTES + 1)->minutes();

    $this->post($this->codeUrl, ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('accepts a code only once', function () {
    $service = app(LoginCodeService::class);
    $code = $service->issue('a@example.test');

    expect($service->verify('a@example.test', $code))->toBeTrue()
        ->and($service->verify('a@example.test', $code))->toBeFalse();
});

it('invalidates older codes when a new one is requested', function () {
    $service = app(LoginCodeService::class);
    $old = $service->issue('a@example.test');
    $new = $service->issue('a@example.test');

    expect($service->verify('a@example.test', $old))->toBe($old === $new)
        ->and($service->verify('a@example.test', $new))->toBe($old !== $new);
});

it('rate limits code requests per email address', function () {
    foreach (range(1, 3) as $i) {
        $this->post($this->loginUrl, ['email' => 'x@example.test'])->assertSessionHasNoErrors();
    }

    $this->post($this->loginUrl, ['email' => 'x@example.test'])->assertSessionHasErrors('email');
    Mail::assertSentCount(3);
});

it('does not accept a code requested for another fanclub', function () {
    $other = Fanclub::factory()->create();
    $user = member($this->fanclub);
    member($other);
    $code = requestLoginCode($this->loginUrl, $user->email);

    $this->post("/{$other->slug}/anmelden/code", ['code' => $code])
        ->assertRedirect("/{$other->slug}/anmelden");

    $this->assertGuest();
});

it('does not send platform login codes to non-admins but responds the same way', function () {
    $user = User::factory()->create();

    $this->post('/plattform/anmelden', ['email' => $user->email])
        ->assertRedirect('/plattform/anmelden/code');

    Mail::assertNothingSent();
});

it('logs in platform admins and then requires 2FA setup', function () {
    $admin = User::factory()->platformAdmin()->create();
    $code = requestLoginCode('/plattform/anmelden', $admin->email);

    $this->post('/plattform/anmelden/code', ['code' => $code])->assertRedirect('/plattform');
    $this->assertAuthenticatedAs($admin);

    $this->get('/plattform')->assertRedirect('/zwei-faktor/einrichten');
});

it('logs out', function () {
    $user = member($this->fanclub);

    $this->actingAs($user)->post("/{$this->fanclub->slug}/abmelden")->assertRedirect("/{$this->fanclub->slug}");
    $this->assertGuest();
});
