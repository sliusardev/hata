<?php

namespace Hata\Support\View;

use ArrayAccess;

/**
 * Remembers no compiled view path. Laravel 13.50.0 keeps them by view alone, while Blaze swaps the compiler's cache
 * folder as it folds a component: the folded file is then required in place of the compiled one and the page dies with
 * "Call to undefined function". Fixed in laravel/framework#63273, so only 13.50.0 gets this.
 *
 * @implements ArrayAccess<string, string>
 */
final class ForgetfulPaths implements ArrayAccess
{
    public function offsetExists(mixed $offset): bool
    {
        return false;
    }

    public function offsetGet(mixed $offset): ?string
    {
        return null;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}
