<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To the platform admins: a fanclub's demo ends in a few days or has ended. Plain values only.
 */
class DemoEndingMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $endsOn,
        public readonly bool $ended,
        public readonly string $platformUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->ended ? 'Demo beendet' : 'Demo endet bald').' – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.demo-ending', text: 'mail.demo-ending');
    }
}
