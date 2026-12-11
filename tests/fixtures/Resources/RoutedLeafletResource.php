<?php

namespace Tests\Fixtures\Resources;

use Illuminate\Database\Eloquent\Model;

/**
 * Leaflets whose pages come from the site's own route, not from Hata's public addresses: `getPublicUrl()` returns it.
 * Not registered by default: the tests register it.
 */
class RoutedLeafletResource extends LeafletResource
{
    public function getPublicUrl(Model $record, ?string $locale = null): ?string
    {
        return url('/leaflet-pages/'.$record->getKey());
    }
}
