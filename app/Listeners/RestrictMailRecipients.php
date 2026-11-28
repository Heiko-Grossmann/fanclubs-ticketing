<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Staging safety net: only addresses of allowed domains (mail.allowed_recipient_domains)
 * receive mails, so tests never reach real persons. A mail with any other recipient
 * is not sent at all. Without configured domains nothing is restricted.
 */
class RestrictMailRecipients
{
    public function handle(MessageSending $event): bool
    {
        $allowed = config('mail.allowed_recipient_domains', []);

        if ($allowed === []) {
            return true;
        }

        $message = $event->message;
        $recipients = [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()];

        $blocked = array_filter($recipients, function (Address $address) use ($allowed): bool {
            $domain = strtolower(substr(strrchr($address->getAddress(), '@') ?: '', 1));

            return ! in_array($domain, $allowed, true);
        });

        if ($blocked === []) {
            return true;
        }

        // Only domains in the log (no personal data).
        Log::warning('Mail not sent: recipient domain not allowed on this environment.', [
            'subject' => $message->getSubject(),
            'domains' => array_values(array_unique(array_map(
                fn (Address $a) => strtolower(substr(strrchr($a->getAddress(), '@') ?: '', 1)), $blocked,
            ))),
        ]);

        return false;
    }
}
