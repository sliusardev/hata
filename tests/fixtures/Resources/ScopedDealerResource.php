<?php

namespace Tests\Fixtures\Resources;

/**
 * Flat public pages at `/dealers/<slug>` of the dealers behind a global scope. Not registered by default.
 */
class ScopedDealerResource extends DealerResource
{
    public static string $model = ScopedDealer::class;

    public function key(): string
    {
        return 'dealers';
    }
}
