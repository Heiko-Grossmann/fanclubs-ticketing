<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One-time information to an address on the member list: the platform exists, log in with this address.
 * Not requested by the recipient, so it has no fallback provider and waits about a week for the main one.
 */
class MemberWelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 30;

    /** @var list<int> Seconds between attempts, the last value repeats. */
    public array $backoff = [300, 1800, 21600];

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $firstName,
        public readonly string $fanclubUrl,
        public readonly string $privacyUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Auswärtsfahrten jetzt online buchen – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.member-welcome', text: 'mail.member-welcome');
    }
}
