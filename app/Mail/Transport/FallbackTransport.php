<?php

namespace App\Mail\Transport;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Tries the configured mailers in order (mail.mailers.fallback.mailers, e.g. Scaleway, then the server's own
 * Postfix). A mailer that fails is skipped by every process for `retry_after` seconds (shared cache), so a
 * provider outage costs one timeout, not one per login at booking start. The last mailer is always tried.
 *
 * Unlike Laravel's "failover" transport, the down state survives the request (PHP-FPM forgets it otherwise).
 */
final class FallbackTransport implements TransportInterface
{
    private const CACHE_PREFIX = 'mail-transport-down:';

    /**
     * @param  list<string>  $mailers
     */
    public function __construct(
        private readonly MailManager $manager,
        private readonly Cache $cache,
        private readonly array $mailers,
        private readonly int $retryAfter,
    ) {
        if ($mailers === []) {
            throw new \InvalidArgumentException('The fallback mail transport needs at least one mailer.');
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $last = array_key_last($this->mailers);
        $error = null;

        foreach ($this->mailers as $index => $name) {
            if ($index !== $last && $this->cache->has(self::CACHE_PREFIX.$name)) {
                continue;
            }

            try {
                // Resolved per send: the login form shortens the SMTP timeout for its request just before sending.
                return $this->manager->mailer($name)->getSymfonyTransport()->send($message, $envelope);
            } catch (TransportExceptionInterface $e) {
                $error = $e;
                $this->markDown($name, $e, $index === $last);
            }
        }

        throw $error ?? new TransportException('No mailer was available.');
    }

    public function __toString(): string
    {
        return 'fallback('.implode(', ', $this->mailers).')';
    }

    private function markDown(string $name, TransportExceptionInterface $e, bool $isLast): void
    {
        // Logged once per outage window; class only, the message may contain addresses or credentials.
        if ($this->cache->add(self::CACHE_PREFIX.$name, true, $this->retryAfter)) {
            Log::warning($isLast ? 'Last mail transport failed' : 'Mail transport failed, using the next one', [
                'mailer' => $name,
                'exception' => $e::class,
                'code' => $e->getCode(),
                'retry_after' => $this->retryAfter,
            ]);
        }
    }
}
