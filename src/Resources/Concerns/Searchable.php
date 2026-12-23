<?php

namespace Hata\Resources\Concerns;

use Hata\Support\Search\ContainsTerm;
use Hata\Support\Search\IndexText;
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
     * The index text of the given values: the non-empty ones, joined by spaces, lowercased and cut to what the column
     * holds (`IndexText`).
     *
     * @param  array<int|string, mixed>  $texts
     */
    public static function searchableText(array $texts): string
    {
        $parts = array_filter(
            array_map(fn (mixed $text): string => is_scalar($text) ? trim((string) $text) : '', $texts),
            fn (string $text): bool => $text !== '',
        );

        return IndexText::whole(implode(' ', $parts));
    }

    /**
     * Sets `search_index` from the given values; the caller saves the record. Every writer of the index goes through
     * here (the resource engine's save, the shared values written to a group, linking, `hata:resources-reindex-search`), so a
     * model with an index of its own (`Entry`) overrides `searchIndexOf()` and all of them write the same text.
     *
     * @param  array<int|string, mixed>  $texts
     */
    public function fillSearchIndex(array $texts): void
    {
        $this->setAttribute('search_index', $this->searchIndexOf($texts));
    }

    /**
     * The record's index text, given the text of the resource's `searchable()` fields and columns: those joined
     * (`searchableText()`). A model that builds its index from its own source overrides it.
     *
     * @param  array<int|string, mixed>  $texts
     */
    protected function searchIndexOf(array $texts): string
    {
        return static::searchableText($texts);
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

        ContainsTerm::where($query, $this->qualifyColumn('search_index'), $term);
    }
}
