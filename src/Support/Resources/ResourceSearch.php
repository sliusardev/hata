<?php

namespace Hata\Support\Resources;

use Hata\Resources\Concerns\Searchable;
use Hata\Support\Search\ContainsTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * How the admin finds a resource's records by a typed term (the translation picker, the link picker, a relationship
 * `Select`'s search): the search index when the model is `Searchable`, else a case-insensitive "contains" on the title
 * column; no column finds nothing. Adds a condition to the query, runs none.
 */
final class ResourceSearch
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function narrow(Builder $query, string $term, ?string $title): Builder
    {
        $model = $query->getModel();

        if (in_array(Searchable::class, class_uses_recursive($model), true)) {
            return $query->scopes(['search' => [$term]]);
        }

        if ($title === null) {
            return $query->whereRaw('1 = 0');
        }

        ContainsTerm::where($query, $model->qualifyColumn($title), $term, lower: true);

        return $query;
    }
}
