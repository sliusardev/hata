<?php

namespace Hata\Inbox\Channels;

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
        private readonly ?string $adminUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress)],
            subject: $this->heading(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'hata::mail.form-message',
            text: 'hata::mail.form-message-text',
            with: [
                'heading' => $this->heading(),
                'fields' => $this->message->filledFields(),
                'pageUrl' => $this->message->page_url,
                'adminUrl' => $this->adminUrl,
            ],
        );
    }

    private function heading(): string
    {
        return (string) __('hata::inbox.mail.subject', ['number' => $this->message->number, 'form' => $this->message->form->name]);
    }
}
