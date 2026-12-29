<?php

namespace Hata\Payments;

use Hata\Support\PublicSite\PathSegment;
use InvalidArgumentException;

/**
 * The first segment of the payments' addresses (`hata.payments.path`).
 */
final class PaymentsPath
{
    /**
     * @throws InvalidArgumentException when payments may not use it (`PathSegment`), or the public forms have it
     */
    public static function resolve(): string
    {
        return PathSegment::resolve('hata.payments.path', 'pay', [config('hata.forms.path')]);
    }
}
