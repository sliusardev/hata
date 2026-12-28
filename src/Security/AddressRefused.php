<?php

namespace Hata\Security;

use RuntimeException;

/**
 * An address that may not be blocked; the message is a translation key.
 */
final class AddressRefused extends RuntimeException
{
    public function text(): string
    {
        return (string) __($this->getMessage());
    }
}
