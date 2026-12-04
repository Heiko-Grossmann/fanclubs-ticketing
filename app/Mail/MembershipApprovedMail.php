<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MembershipApprovedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $loginUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Du bist freigeschaltet – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.membership-approved', text: 'mail.membership-approved');
    }
}
