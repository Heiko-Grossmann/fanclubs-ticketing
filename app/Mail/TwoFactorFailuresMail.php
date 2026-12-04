<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Security notice: repeated wrong authenticator codes for the user's account. Whoever got that far
 * already had a login code from the user's mailbox. Plain values only.
 */
class TwoFactorFailuresMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?string $name,
        public readonly int $failures,
        public readonly string $at,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Sicherheitshinweis: falsche Codes bei deiner Anmeldung');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.two-factor-failures', text: 'mail.two-factor-failures');
    }
}
