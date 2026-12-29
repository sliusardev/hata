<?php

namespace Hata\Inbox;

use Hata\Support\PublicSite\PathSegment;
use InvalidArgumentException;

/**
 * The first segment of the public forms' addresses (`hata.forms.path`).
 */
final class FormsPath
{
    /**
     * @throws InvalidArgumentException when the forms may not use it (`PathSegment`)
     */
    public static function resolve(): string
    {
        return PathSegment::resolve('hata.forms.path', 'f');
    }
}
