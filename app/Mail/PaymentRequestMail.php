<?php

namespace App\Mail;

use App\Support\GiroCode;
use App\Support\Iban;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Payment request with bank details and GiroCode. Money goes directly to the fanclub. Plain values only.
 */
class PaymentRequestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $fanclubName,
        public readonly string $tripTitle,
        public readonly string $reference,
        public readonly int $amountCents,
        public readonly string $dueDate,
        public readonly string $holder,
        public readonly string $iban,
        public readonly ?string $bic,
        public readonly array $lines,
        public readonly string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Zahlungsaufforderung {$this->reference} – {$this->tripTitle}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.html.payment-request',
            text: 'mail.payment-request-text',
            with: [
                'amount' => Money::format($this->amountCents),
                'ibanFormatted' => Iban::format($this->iban),
                'giroCodePng' => (new GiroCode($this->holder, $this->iban, $this->bic, $this->amountCents, $this->reference))->png(),
            ],
        );
    }
}
