<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Security notice: the fanclub's bank account for payment requests was changed. Goes to all active admins
 * (including the one who changed it) and the fanclub's contact addresses. IBANs masked, plain values only.
 */
class BankAccountChangedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly ?string $oldAccount,
        public readonly ?string $newAccount,
        public readonly string $changedBy,
        public readonly string $changedAt,
        public readonly string $settingsUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Bankverbindung geändert – {$this->fanclubName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.bank-account-changed', text: 'mail.bank-account-changed');
    }
}
