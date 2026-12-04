<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent to the contact person when the platform admin rejects an access request.
 * Plain values only: the request itself is deleted right after queuing.
 */
class FanclubRequestRejectedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly string $firstName,
        public readonly ?string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Deine Anfrage für '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.fanclub-request-rejected', text: 'mail.fanclub-request-rejected');
    }
}
