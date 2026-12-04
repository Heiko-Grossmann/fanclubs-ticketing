<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation of a (follow-up) booking to the member's login e-mail. Plain values only.
 */
class OrderConfirmationMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines  booked items of this submission
     */
    public function __construct(
        public readonly string $fanclubName,
        public readonly string $tripTitle,
        public readonly string $orderNumber,
        public readonly array $lines,
        public readonly string $total,
        public readonly bool $isFollowUp,
        public readonly bool $hasRequests,
        public readonly bool $hasWaitlist,
        public readonly string $orderUrl,
        public readonly bool $hasReserved = false,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->isFollowUp ? 'Deine Nachbuchung' : ($this->hasRequests ? 'Deine Ticketanfrage' : 'Deine Bestellung');

        return new Envelope(subject: "{$subject} {$this->orderNumber} – {$this->tripTitle}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.order-confirmation', text: 'mail.order-confirmation');
    }
}
