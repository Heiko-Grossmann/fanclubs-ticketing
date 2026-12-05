<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A fanclub reached 90 % or 100 % of the accesses of its tariff. To its admins and the platform admins. Plain values only.
 */
class MemberLimitMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $fanclubName,
        public readonly int $used,
        public readonly int $limit,
        public readonly bool $full,
        public readonly string $tariff,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->full ? 'Keine freien Zugänge mehr' : 'Zugänge fast ausgeschöpft').' – '.$this->fanclubName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.html.member-limit', text: 'mail.member-limit');
    }
}
