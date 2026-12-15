<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Address as SymfonyAddress;
use Symfony\Component\Mime\Email;

/**
 * Support request from a signed-in user to the platform team (platform.support_email). Replies go to the user.
 * Not stored in the database. Plain values only.
 */
class SupportRequestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $senderName,
        public readonly string $senderEmail,
        public readonly ?string $fanclubName,
        public readonly ?string $fanclubSlug,
        public readonly string $roles,
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly string $sentAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->senderEmail, $this->senderName)],
            subject: 'Supportanfrage: '.$this->subjectLine,
            // Laravel would append to the default Reply-To (mail.reply_to); replies must go to the user only.
            using: [fn (Email $message) => $message->replyTo(new SymfonyAddress($this->senderEmail, $this->senderName))],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.support-request', text: 'mail.support-request');
    }
}
