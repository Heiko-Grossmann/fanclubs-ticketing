<?php

namespace App\Mail;

use App\Mail\Concerns\NotRequestedByRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Information for a newly added fanclub admin. Plain values only.
 */
class FanclubAdminAddedMail extends Mailable implements ShouldQueue
{
    use NotRequestedByRecipient, Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $adminUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Du bist jetzt Admin – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.fanclub-admin-added', text: 'mail.fanclub-admin-added');
    }
}
