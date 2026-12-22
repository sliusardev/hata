<?php

namespace Hata\Redirects;

use InvalidArgumentException;

/**
 * An address or a pair a redirect cannot be made of. `$reason` names the line in `hata::redirects.problems`, `$field`
 * the side it is about.
 */
final class InvalidAddress extends InvalidArgumentException
{
    public function __construct(public readonly string $reason, public readonly string $field)
    {
        parent::__construct("A redirect's {$field} was refused: {$reason}.");
    }

    public function text(): string
    {
        return (string) __('hata::redirects.problems.'.$this->reason);
    }
}
