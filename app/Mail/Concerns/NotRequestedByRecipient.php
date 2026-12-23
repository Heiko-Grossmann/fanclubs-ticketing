<?php

namespace App\Mail\Concerns;

/**
 * For mails the recipient did not ask for. AWS only allows requested mails, so these never go through
 * the fallback provider (Amazon SES): send them with Mail::mailer(TheMail::unrequestedMailer()).
 * During an outage they wait in the queue, about a week in total.
 */
trait NotRequestedByRecipient
{
    public int $tries = 30;

    /** @var list<int> Seconds between attempts, the last value repeats. */
    public array $backoff = [300, 1800, 21600];

    /** Null = default mailer. */
    public static function unrequestedMailer(): ?string
    {
        return config('mail.default') === 'fallback' ? config('mail.mailers.fallback.unrequested') : null;
    }
}
