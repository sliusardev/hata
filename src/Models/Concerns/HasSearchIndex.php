<?php

namespace Hata\Models\Concerns;

use Hata\Support\Search\ContainsTerm;
use Hata\Support\Search\IndexText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps a lowercased "search_index" column (`searchIndexColumn()`) in sync for case-insensitive search that behaves
 * the same on SQLite and MySQL, including non-ASCII (e.g. Cyrillic) text.
 *
 * @phpstan-require-extends Model
 */
trait HasSearchIndex
{
    /**
     * The text that search_index is built from.
     */
    abstract protected function searchIndexSource(): string;

    /**
     * The column that holds it.
     */
    protected function searchIndexColumn(): string
    {
        return 'search_index';
    }

    public static function bootHasSearchIndex(): void
    {
        static::saving(function (self $model): void {
            $model->setAttribute($model->searchIndexColumn(), IndexText::whole($model->searchIndexSource()));
        });
    }

    /**
     * Limit the query to records whose searchable text contains the term, ignoring case; `%` and `_` in the term are text.
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        ContainsTerm::where($query, $this->searchIndexColumn(), $term);
    }
}
