<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Builder;

/**
 * A dealer behind a global scope of the site's own (the "active" dealers: every city but `closed`), so a record that
 * exists can be hidden from every query.
 */
class ScopedDealer extends Dealer
{
    protected static function booted(): void
    {
        static::addGlobalScope('active', fn (Builder $query) => $query->where('city', '!=', 'closed'));
    }
}
