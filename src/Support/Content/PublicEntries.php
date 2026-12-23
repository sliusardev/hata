<?php

namespace Hata\Support\Content;

use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Support\Resources\ResourceSource;
use Illuminate\Database\Eloquent\Builder;

/**
 * Narrows a query of content records to those whose public pages open: published, dated and live, of the given types,
 * and within a type's own `getPublicEloquentQuery()` where a site overrides it (a subquery, so no query more; none in
 * the statement for a type that does not).
 *
 * @internal
 */
final class PublicEntries
{
    /**
     * @param  Builder<Entry>  $query
     * @param  iterable<ContentType>  $types  none: no record
     * @return Builder<Entry>
     */
    public static function ofTypes(Builder $query, iterable $types): Builder
    {
        $plain = [];
        $narrowed = [];

        foreach ($types as $type) {
            if (ResourceSource::narrows($type)) {
                $narrowed[] = $type;
            } else {
                $plain[] = $type->key();
            }
        }

        $query->public();

        if ($narrowed === []) {
            return $query->whereIn($query->qualifyColumn('type'), $plain);
        }

        return $query->where(function (Builder $query) use ($plain, $narrowed): void {
            $query->whereIn($query->qualifyColumn('type'), $plain);

            foreach ($narrowed as $type) {
                $public = $type->getPublicEloquentQuery();

                $query->orWhere(fn (Builder $query) => $query
                    ->where($query->qualifyColumn('type'), $type->key())
                    ->whereIn($query->qualifyColumn('id'), $public->setEagerLoads([])->reorder()->select($public->qualifyColumn('id'))));
            }
        });
    }
}
