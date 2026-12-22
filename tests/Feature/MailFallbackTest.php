<?php

use App\Mail\Transport\FallbackTransport;
use App\Models\Fanclub;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/*
| MAIL_MAILER=fallback: the mail provider first, the server's Postfix if it fails. A failed provider is
| skipped for retry_after seconds, so an outage at booking start costs one timeout, not one per login.
*/

final class FailingTestTransport implements TransportInterface
{
    public static int $calls = 0;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        self::$calls++;

        throw new TransportException('Connection to "smtp.example.test:587" timed out.');
    }

    public function __toString(): string
    {
        return 'failing-test';
    }
}

beforeEach(function () {
    FailingTestTransport::$calls = 0;
    Mail::extend('failing-test', fn () => new FailingTestTransport);

    config([
        'mail.default' => 'fallback',
        'mail.mailers.provider' => ['transport' => 'failing-test'],
        'mail.mailers.backup' => ['transport' => 'array'],
        'mail.mailers.fallback.mailers' => ['provider', 'backup'],
        'mail.mailers.fallback.retry_after' => 120,
    ]);
    Mail::purge('fallback');
});

function backupMessages(): array
{
    return Mail::mailer('backup')->getSymfonyTransport()->messages()->all();
}

it('is configured for the servers as provider first, then the server Postfix', function () {
    $config = require config_path('mail.php');

    expect($config['mailers']['fallback']['mailers'])->toBe(['smtp', 'server'])
        ->and($config['mailers']['server']['path'])->toBe('/usr/sbin/sendmail -t -i')
        ->and(Mail::mailer('fallback')->getSymfonyTransport())->toBeInstanceOf(FallbackTransport::class);
});

it('sends through the next mailer when the provider fails and logs it once', function () {
    Log::spy();

    Mail::raw('Hallo', fn ($m) => $m->to('a@example.test')->subject('Eins'));
    Mail::raw('Hallo', fn ($m) => $m->to('b@example.test')->subject('Zwei'));

    expect(backupMessages())->toHaveCount(2);
    Log::shouldHaveReceived('warning')->once()
        ->withArgs(fn (string $message, array $context) => $message === 'Mail transport failed, using the next one'
            && $context['mailer'] === 'provider' && ! str_contains(json_encode($context), 'example.test'));
});

it('skips a failed provider until retry_after has passed, then tries it again', function () {
    Mail::raw('Hallo', fn ($m) => $m->to('a@example.test'));
    Mail::raw('Hallo', fn ($m) => $m->to('b@example.test'));
    expect(FailingTestTransport::$calls)->toBe(1);

    $this->travel(121)->seconds();
    Mail::raw('Hallo', fn ($m) => $m->to('c@example.test'));

    expect(FailingTestTransport::$calls)->toBe(2)->and(backupMessages())->toHaveCount(3);
});

it('keeps the provider when it works', function () {
    config(['mail.mailers.fallback.mailers' => ['backup', 'provider']]);
    Mail::purge('fallback');

    Mail::raw('Hallo', fn ($m) => $m->to('a@example.test'));

    expect(backupMessages())->toHaveCount(1)->and(FailingTestTransport::$calls)->toBe(0);
});

it('always tries the last mailer and throws when every mailer fails', function () {
    config(['mail.mailers.fallback.mailers' => ['provider', 'provider2'], 'mail.mailers.provider2' => ['transport' => 'failing-test']]);
    Mail::purge('fallback');

    expect(fn () => Mail::raw('Hallo', fn ($m) => $m->to('a@example.test')))->toThrow(TransportException::class);
    expect(fn () => Mail::raw('Hallo', fn ($m) => $m->to('b@example.test')))->toThrow(TransportException::class);

    // First send: both tried. Second: the provider is skipped, the last mailer is tried anyway.
    expect(FailingTestTransport::$calls)->toBe(3);
});

it('waits for a stalled provider only once, with the short login timeout', function () {
    // Accepts connections but never answers, like Scaleway on 14./15.12.2026.
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
    config([
        'mail.mailers.fallback.mailers' => ['smtp', 'backup'],
        'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => $port, 'timeout' => 30],
        'platform.login_codes.mail_timeout' => 1,
    ]);
    Mail::purge('fallback');
    Mail::purge('smtp');
    $fanclub = Fanclub::factory()->create();

    $start = microtime(true);
    $this->post("/{$fanclub->slug}/anmelden", ['email' => member($fanclub)->email])->assertSessionMissing('code_not_sent');
    $first = microtime(true) - $start;

    $start = microtime(true);
    $this->post("/{$fanclub->slug}/anmelden", ['email' => member($fanclub)->email])->assertSessionMissing('code_not_sent');
    $second = microtime(true) - $start;

    // Connections waiting in the backlog = how often the provider was tried.
    $attempts = 0;
    while (@stream_socket_accept($server, 0)) {
        $attempts++;
    }
    fclose($server);

    expect($attempts)->toBe(1)
        ->and($first)->toBeLessThan(5.0)
        ->and($second)->toBeLessThan(0.5)
        ->and(backupMessages())->toHaveCount(2);
});

it('delivers the login code through the server when the provider is down', function () {
    $fanclub = Fanclub::factory()->create();
    $user = member($fanclub);

    $this->post("/{$fanclub->slug}/anmelden", ['email' => $user->email])
        ->assertRedirect("/{$fanclub->slug}/anmelden/code")
        ->assertSessionMissing('code_not_sent');

    $messages = backupMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getEnvelope()->getRecipients()[0]->getAddress())->toBe($user->email);
});
