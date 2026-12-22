<?php

namespace Hata\Exports;

use DateTimeInterface;

/**
 * A day without a time (a `date` cast): written as it is, in no timezone.
 */
final readonly class DateOnly
{
    public function __construct(public DateTimeInterface $date) {}
}
