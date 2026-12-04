<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To fanclub admins. Only plain values, no tenant models (queue workers have no fanclub context).
 */
class MembershipRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $memberName,
        public readonly string $adminUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neue Registrierung wartet auf Freigabe – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.membership-requested', text: 'mail.membership-requested');
    }
}
