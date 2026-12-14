<?php

namespace Hata\Support\Database;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * A raw SQL fragment whose `%s` are the columns, then the values, wrapped and quoted by the query's own grammar when the
 * query is built (`replace(%s, '/', ' ')` with `entries.path`): qualified column names in raw SQL on SQLite, MySQL and
 * PostgreSQL alike, usable where a column goes (`orderBy()`). The values are quoted strings, for short known values
 * (a language code), not for input.
 */
final readonly class ColumnsSql implements Expression
{
    /**
     * @param  list<string>  $columns
     * @param  list<string>  $values
     */
    public function __construct(private string $sql, private array $columns, private array $values = []) {}

    public function getValue(Grammar $grammar): string
    {
        return vsprintf($this->sql, [...array_map($grammar->wrap(...), $this->columns), ...array_map($grammar->quoteString(...), $this->values)]);
    }
}
