<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Confirmation that the fanclub received the payment. Plain values only.
 */
class PaymentReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $tripTitle,
        public readonly string $orderNumber,
        public readonly string $amount,
        public readonly string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Zahlung eingegangen {$this->orderNumber} – {$this->tripTitle}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.payment-received', text: 'mail.payment-received');
    }
}
