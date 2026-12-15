<?php

use App\Models\Fanclub;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/*
| Login codes are sent within the request. A failing or stalled mail provider must neither block the page
| nor end in an error page (found on staging during a provider incident, 15.12.2026).
*/

beforeEach(function () {
    $this->fanclub = Fanclub::factory()->create();
    $this->loginUrl = "/{$this->fanclub->slug}/anmelden";
    $this->codeUrl = "/{$this->fanclub->slug}/anmelden/code";

    // Accepts connections (kernel backlog) but never answers, like a stalled SMTP server.
    $this->server = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($this->server, false), ':'), 1);

    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.url' => null,
        'mail.mailers.smtp.scheme' => null,
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => $port,
        'mail.mailers.smtp.username' => null,
        'mail.mailers.smtp.password' => null,
        'platform.login_codes.mail_timeout' => 1,
    ]);
    Mail::purge('smtp');
});

afterEach(function () {
    if (is_resource($this->server)) {
        fclose($this->server);
    }
});

it('gives up on a stalled mail server and tells the user', function () {
    Log::spy();
    $user = member($this->fanclub);
    $start = microtime(true);

    $this->post($this->loginUrl, ['email' => $user->email])->assertRedirect($this->codeUrl);

    expect(microtime(true) - $start)->toBeLessThan(5.0);
    $this->get($this->codeUrl)->assertOk()
        ->assertSee('Der Code konnte gerade nicht verschickt werden.')
        ->assertSee($user->email)
        ->assertDontSee('haben wir einen Code an');
    Log::shouldHaveReceived('error')->once()
        ->withArgs(fn (string $message, array $context) => $message === 'Login code mail could not be sent'
            && ! str_contains(json_encode($context), $user->email));
});

it('handles a refused connection and keeps the code valid for a late mail', function () {
    fclose($this->server);
    $user = member($this->fanclub);

    $this->post($this->loginUrl, ['email' => $user->email])
        ->assertRedirect($this->codeUrl)
        ->assertSessionHas('code_not_sent', true);

    expect(LoginCode::sole()->expires_at->isFuture())->toBeTrue();
});

it('shows no notice on the platform login, so staff addresses are not revealed', function () {
    fclose($this->server);
    $staff = User::factory()->platformAdmin()->create();

    $this->post('/plattform/anmelden', ['email' => $staff->email])
        ->assertRedirect('/plattform/anmelden/code')
        ->assertSessionMissing('code_not_sent');
    $this->get('/plattform/anmelden/code')->assertOk()->assertSee('haben wir einen Code an');
});

it('shows the usual text when the mail was sent', function () {
    Mail::fake();
    $user = member($this->fanclub);

    $this->post($this->loginUrl, ['email' => $user->email])->assertSessionMissing('code_not_sent');
    $this->get($this->codeUrl)->assertSee('haben wir einen Code an')->assertDontSee('konnte gerade nicht verschickt werden');
});
