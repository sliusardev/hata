<?php

namespace Hata\Inbox\Channels;

use Hata\Inbox\MessageText;
use Hata\Models\InboxMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The letter about a new message: its fields, HTML and text. Never queued: the delivery it belongs to is.
 */
final class FormMessageMail extends Mailable
{
    public function __construct(
        private readonly InboxMessage $message,
        private readonly ?string $replyToAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress)],
            subject: MessageText::heading($this->message),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'hata::mail.form-message',
            text: 'hata::mail.form-message-text',
            with: [
                'heading' => MessageText::heading($this->message),
                'fields' => $this->message->filledFields(),
                'pageUrl' => $this->message->page_url,
                'adminUrl' => MessageText::adminUrl($this->message),
                'text' => MessageText::of($this->message),
            ],
        );
    }
}
