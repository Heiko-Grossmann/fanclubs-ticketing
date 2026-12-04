<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tickets moved up from the waitlist and are now reserved. Plain values only.
 */
class WaitlistPromotedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines  promoted tickets
     */
    public function __construct(
        public readonly string $fanclubName,
        public readonly string $tripTitle,
        public readonly string $orderNumber,
        public readonly array $lines,
        public readonly string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Von der Warteliste nachgerückt: {$this->orderNumber} – {$this->tripTitle}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.waitlist-promoted', text: 'mail.waitlist-promoted');
    }
}
