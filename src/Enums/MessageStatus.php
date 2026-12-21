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
}
