<?php

namespace Hata\Support\PublicSite;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The row locks a save of a record with a public address takes before it builds a path from its parent, shared by
 * content's records (`EntryPaths::lockForSave()`) and the records of resources with public pages
 * (`ResourcePaths::lockForSave()`): the rows are locked in the order of their key, so two saves that lock the same
 * rows never wait on each other's, and read fresh, so the path is built from what is stored now, not from what the
 * page loaded.
 */
final class SaveLock
{
    /**
     * Locks the rows of the query whose `$column` holds one of `$keys` (`FOR UPDATE`, in the column's order) and
     * returns them read fresh, keyed by the column. One query; none without keys.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int|string>  $keys
     * @param  list<string>  $columns
     * @return Collection<array-key, TModel>
     */
    public static function rows(Builder $query, string $column, array $keys, array $columns = ['*']): Collection
    {
        if ($keys === []) {
            return $query->getModel()->newCollection();
        }

        $qualified = $query->getModel()->qualifyColumn($column);

        return $query->whereIn($qualified, $keys)->orderBy($qualified)->lockForUpdate()->get($columns)->keyBy($column);
    }

    /**
     * Whether a record at `$path` is the record at `$ancestor` or below it (filing the record there would file it
     * under itself). Both paths in one language.
     */
    public static function isAtOrBelow(string $path, string $ancestor): bool
    {
        return $path === $ancestor || str_starts_with($path, $ancestor.'/');
    }
}
