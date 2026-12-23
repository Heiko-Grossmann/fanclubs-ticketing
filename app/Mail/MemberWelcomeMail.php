<?php

namespace App\Mail;

use App\Mail\Concerns\NotRequestedByRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One-time information to an address on the member list: the platform exists, log in with this address.
 */
class MemberWelcomeMail extends Mailable implements ShouldQueue
{
    use NotRequestedByRecipient, Queueable;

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
