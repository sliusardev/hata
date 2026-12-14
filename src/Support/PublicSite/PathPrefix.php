<?php

namespace Hata\Support\PublicSite;

use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;

/**
 * The one statement that moves the rows below a path to a new one (`ResourcePaths::moveDescendants()`), so its
 * driver-specific SQL lives once.
 */
final class PathPrefix
{
    /**
     * The most paths one statement of a move names (the redirects it deletes and inserts), so a move of many records
     * stays below the databases' bound-parameter limits (PostgreSQL's 65 535, SQLite's 32 766): one statement per
     * chunk.
     */
    public const int CHUNK = 500;

    /**
     * Gives every row of `$rows` (a query of one table, narrowed by its `where`s: the language, a shared table's
     * resource, a record left out) whose `path` starts with `$oldPath/` the prefix `$newPath` instead (and `$updatedAt`
     * the time, when given), in one `UPDATE` whatever the number of rows. The table and the columns go through the
     * connection's grammar, so a table prefix applies as to every other query. The model's global scopes are dropped
     * (trashed rows move too); only the query's own `where`s narrow it. Returns the number of rows moved.
     *
     * @param  Builder<covariant Model>  $rows
     */
    public static function replace(Builder $rows, string $oldPath, string $newPath, ?string $updatedAt = 'updated_at'): int
    {
        // without the model's global scopes: a `SoftDeletes` scope would leave the trashed rows below at the old path
        $query = $rows->withoutGlobalScopes()->toBase()->where($rows->qualifyColumn('path'), 'like', $oldPath.'/%');
        $connection = $rows->getModel()->getConnection();
        $grammar = $connection->getQueryGrammar();
        $set = [$grammar->wrap('path').' = '.self::swap($connection, $oldPath)];
        $bindings = [$newPath];

        if ($updatedAt !== null) {
            $set[] = $grammar->wrap($updatedAt).' = ?';
            $bindings[] = now();
        }

        return $connection->update(
            'UPDATE '.$grammar->wrapTable($query->from).' SET '.implode(', ', $set).' '.$grammar->compileWheres($query),
            [...$bindings, ...$query->getRawBindings()['where']],
        );
    }

    /**
     * Whether moving the rows below `$oldPath` to `$newPath` would give one of them a path longer than `$max`: one query
     * per query given (the longest path below the old one, `MAX(LENGTH(path))`), none when the path does not change.
     * A public record's save (`ResourcePaths::saving()`) refuses such a move with it, before `replace()` would write a
     * path the column cannot hold.
     *
     * @param  iterable<Builder<covariant Model>>  $queries  the rows that may lie below, one query per table
     */
    public static function overflows(iterable $queries, string $oldPath, string $newPath, int $max): bool
    {
        if ($oldPath === '' || $oldPath === $newPath || strlen($newPath) <= strlen($oldPath)) {
            return false;
        }

        foreach ($queries as $query) {
            $longest = (int) $query->where($query->qualifyColumn('path'), 'like', $oldPath.'/%')->max(self::lengthOf($query->qualifyColumn('path')));

            if ($longest > 0 && $longest - strlen($oldPath) + strlen($newPath) > $max) {
                return true;
            }
        }

        return false;
    }

    /**
     * `LENGTH(<column>)`, the column (qualified with its table) wrapped by the query's grammar.
     */
    private static function lengthOf(string $column): ExpressionContract
    {
        return new readonly class($column) implements ExpressionContract
        {
            public function __construct(private string $column) {}

            public function getValue(Grammar $grammar): string
            {
                return 'LENGTH('.$grammar->wrap($this->column).')';
            }
        };
    }

    /**
     * The SQL value of a row's new path: the new prefix (a binding), then what follows the old one. MySQL and MariaDB
     * need `CONCAT()` (`||` is OR there), while SQLite and PostgreSQL use `||` (PostgreSQL cannot type a bare
     * parameter inside `CONCAT()`).
     */
    private static function swap(Connection $connection, string $oldPath): string
    {
        $rest = 'SUBSTR('.$connection->getQueryGrammar()->wrap('path').', '.(strlen($oldPath) + 1).')';

        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true) ? "CONCAT(?, {$rest})" : "? || {$rest}";
    }
}
