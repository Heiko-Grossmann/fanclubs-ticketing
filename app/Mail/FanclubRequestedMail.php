<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class FanclubRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $contactName,
        public readonly string $platformUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neue Fanclub-Anfrage: '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.fanclub-requested', text: 'mail.fanclub-requested');
    }
}
