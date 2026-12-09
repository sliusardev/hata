<?php

namespace Hata\Resources\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Marks a resource's model as searchable: its `search_index` column (`$table->searchable()` in the migration) holds
 * the lowercased text of the resource's `searchable()` fields and columns, filled by the resource when the record
 * is saved, so the match ignores case the same way on SQLite, MySQL and PostgreSQL, Cyrillic included (as
 * `HasSearchIndex` does for Hata's own models).
 *
 * @phpstan-require-extends Model
 */
trait Searchable
{
    /**
     * The index text of the given values: the non-empty ones, joined by spaces and lowercased.
     *
     * @param  array<int|string, mixed>  $texts
     */
    public static function searchableText(array $texts): string
    {
        $parts = array_filter(
            array_map(fn (mixed $text): string => is_scalar($text) ? trim((string) $text) : '', $texts),
            fn (string $text): bool => $text !== '',
        );

        return mb_strtolower(implode(' ', $parts));
    }

    /**
     * Sets `search_index` from the given values; the caller saves the record.
     *
     * @param  array<int|string, mixed>  $texts
     */
    public function fillSearchIndex(array $texts): void
    {
        $this->setAttribute('search_index', static::searchableText($texts));
    }

    /**
     * The `LIKE` pattern of "contains the term", lowercased, its wildcards (`%`, `_`) and the escape character `!` taken
     * as text: for a `like ? escape '!'` (SQLite has no default escape character, so it is always named).
     */
    public static function containsPattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }

    /**
     * Limits the query to records whose index contains the term, ignoring case; `%` and `_` in the term are text.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $column = $query->getQuery()->getGrammar()->wrap($this->qualifyColumn('search_index'));

        $query->whereRaw($column." like ? escape '!'", [static::containsPattern($term)]);
    }
}
