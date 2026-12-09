<?php

namespace Hata\Tables\Filters;

/**
 * A date attribute within today, the last 7 or 30 days, or this year, in the admin's timezone
 * (`DateFilter::make('created_at')`). Hata's own: Filament has no preset range filter.
 */
class DateFilter extends Filter
{
    protected string $kind = 'date';
}
