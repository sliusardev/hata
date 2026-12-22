<?php

namespace Hata\Enums;

/**
 * Where a message sent to a public form stands (`InboxMessage`).
 */
enum MessageStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Archived = 'archived';
    case Spam = 'spam';

    /**
     * The name in the current language.
     */
    public function label(): string
    {
        return (string) __('hata::inbox.status.'.$this->value);
    }

    /**
     * Its badge's Flux color.
     */
    public function color(): string
    {
        return match ($this) {
            self::New => 'blue',
            self::Read, self::Archived => 'zinc',
            self::Spam => 'red',
        };
    }
}
