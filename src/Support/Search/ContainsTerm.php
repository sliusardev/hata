<?php

namespace Hata\Support\Search;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;

/**
 * "The column contains the term" as a `LIKE` whose wildcards are text: the term lowercased, `%`, `_` and the escape
 * character `!` escaped, and the escape character named (SQLite has none by default), the same on SQLite, MySQL and
 * PostgreSQL. Used by the search of Hata's own models (`HasSearchIndex`), of a resource's model (`Searchable`) and of
 * a relationship `Select`'s fallback.
 */
final class ContainsTerm
{
    /**
     * The `LIKE` pattern of "contains the term", for a `like ? escape '!'`.
     */
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }

    /**
     * Narrows the query to rows whose column (already lowercase, as a search index is) contains the term.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function where(Builder $query, string $column, string $term): void
    {
        $query->whereRaw(new readonly class($column) implements Expression
        {
            public function __construct(private string $column) {}

            public function getValue(Grammar $grammar): string
            {
                return $grammar->wrap($this->column)." like ? escape '!'";
            }
        }, [self::pattern($term)]);
    }
}
