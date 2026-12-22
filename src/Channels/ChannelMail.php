<?php

namespace Hata\Channels;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A message as a letter, HTML and text. Never queued: the delivery it belongs to is.
 */
final class ChannelMail extends Mailable
{
    public function __construct(private readonly ChannelMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->message->replyTo === null ? [] : [new Address($this->message->replyTo)],
            subject: $this->message->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'hata::mail.channel-message',
            text: 'hata::mail.channel-message-text',
            with: [
                'heading' => $this->message->title,
                'fields' => $this->message->fields,
                'pageUrl' => $this->message->pageUrl,
                'adminUrl' => $this->message->url,
                'text' => $this->message->text(),
            ],
        );
    }
}
