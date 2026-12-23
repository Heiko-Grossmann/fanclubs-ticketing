<?php

namespace App\Mail;

use App\Mail\Concerns\NotRequestedByRecipient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class FanclubActivatedMail extends Mailable implements ShouldQueue
{
    use NotRequestedByRecipient, Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $fanclubUrl,
        public readonly string $adminUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dein Fanclub ist freigeschaltet – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.fanclub-activated', text: 'mail.fanclub-activated');
    }
}
