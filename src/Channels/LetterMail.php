<?php

namespace Hata\Channels;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A composed letter. Never queued: the delivery it belongs to is.
 */
final class LetterMail extends Mailable
{
    public function __construct(public readonly Letter $letter) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->letter->replyTo === null ? [] : [new Address($this->letter->replyTo)],
            subject: $this->letter->subject,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'hata::mail.channel-message-text', with: ['text' => $this->letter->text], htmlString: $this->letter->html);
    }
}
