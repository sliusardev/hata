<?php

namespace Hata\Support\PublicSite;

use Closure;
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
     * Locks the rows of the query whose `$column` holds one of `$keys`, and those `$also` adds (a translation group's
     * rows), in one statement (`FOR UPDATE`, in the column's order, so every save takes one table's rows in the same
     * order and two saves never hold one row each while waiting for the other's), and returns them read fresh, keyed
     * by the column. One query; none without keys or `$also`.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int|string>  $keys
     * @param  list<string>  $columns
     * @param  (Closure(Builder<TModel>): void)|null  $also
     * @return Collection<array-key, TModel>
     */
    public static function rows(Builder $query, string $column, array $keys, array $columns = ['*'], ?Closure $also = null): Collection
    {
        if ($keys === [] && $also === null) {
            return $query->getModel()->newCollection();
        }

        $qualified = $query->getModel()->qualifyColumn($column);

        return $query
            ->where(function (Builder $query) use ($qualified, $keys, $also): void {
                $query->whereIn($qualified, $keys);

                if ($also !== null) {
                    $query->orWhere($also);
                }
            })
            ->orderBy($qualified)
            ->lockForUpdate()
            ->get($columns)
            ->keyBy($column);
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
