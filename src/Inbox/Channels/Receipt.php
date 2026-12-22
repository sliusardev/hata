<?php

namespace Hata\Inbox\Channels;

/**
 * What a channel got back for a message it sent: the other side's response code, when there is one.
 */
final class Receipt
{
    public function __construct(public readonly ?int $code = null) {}
}
