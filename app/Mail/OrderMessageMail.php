<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Free-text message from the fanclub admins to the people who ordered for a trip. Plain values only.
 */
class OrderMessageMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $tripTitle,
        public readonly string $orderNumber,
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->subjectLine} – {$this->tripTitle}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.order-message', text: 'mail.order-message');
    }
}
