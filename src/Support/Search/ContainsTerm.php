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
 * the admin's fallback on a resource's title column (`ResourceSearch`).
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
     * Narrows the query to rows whose column contains the term: a column already lowercase (a search index), or with
     * `$lower` any text column, lowercased by the database (`lower(<column>)`).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function where(Builder $query, string $column, string $term, bool $lower = false): void
    {
        $query->whereRaw(self::condition($column, $lower), [self::pattern($term)]);
    }

    /**
     * Puts the rows whose column contains the text before the others: a column already lowercase, or any with `$lower`.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function orderFirst(Builder $query, string $column, string $text, bool $lower = false): void
    {
        $query->orderBy(self::condition($column, $lower, 'case when %s then 0 else 1 end'));
        $query->getQuery()->addBinding(self::pattern($text), 'order');
    }

    private static function condition(string $column, bool $lower, string $as = '%s'): Expression
    {
        return new readonly class($column, $lower, $as) implements Expression
        {
            public function __construct(private string $column, private bool $lower, private string $as) {}

            public function getValue(Grammar $grammar): string
            {
                $column = $grammar->wrap($this->column);

                return sprintf($this->as, ($this->lower ? "lower({$column})" : $column)." like ? escape '!'");
            }
        };
    }
}
