<?php

namespace Hata\Support\Database;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;

/**
 * A descending order with the rows that have no value last, the same on SQLite, MySQL and PostgreSQL (PostgreSQL would
 * put NULLs first): "the newest first" on a date column that may be empty.
 */
final class NullsLast
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  string  $column  qualified when the query may join
     * @return Builder<TModel>
     */
    public static function orderByDesc(Builder $query, string $column): Builder
    {
        return $query->orderBy(new readonly class($column) implements Expression
        {
            public function __construct(private string $column) {}

            public function getValue(Grammar $grammar): string
            {
                return 'case when '.$grammar->wrap($this->column).' is null then 1 else 0 end';
            }
        })->orderByDesc($column);
    }
}
