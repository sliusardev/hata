<?php

namespace Tests\Fixtures\Pages;

use Hata\Tables\Record;

/**
 * A record of `ArrayReportPage`'s array, with casts of its own.
 */
class ArrayReportRecord extends Record
{
    protected $casts = ['released' => 'date', 'stars' => 'integer'];
}
