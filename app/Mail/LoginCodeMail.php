<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent synchronously (not queued): the user is waiting for the code.
 */
class LoginCodeMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $contextName,
        public readonly int $ttlMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Dein Anmeldecode für '.$this->contextName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.login-code', text: 'mail.login-code');
    }
}
