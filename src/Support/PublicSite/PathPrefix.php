<?php

namespace Hata\Support\PublicSite;

use Illuminate\Database\Connection;

/**
 * The one statement that moves the rows below a path to a new one: content's records (`EntryPaths::move()`) and the
 * records of resources with public pages (`ResourcePaths::move()`) share it, so its driver-specific SQL lives once.
 */
final class PathPrefix
{
    /**
     * Gives every row of the table whose `path` starts with `$oldPath/` the prefix `$newPath` instead (and `$updatedAt`
     * the time, when given), in one `UPDATE` whatever the number of rows. `$where` narrows by equality, a null value
     * meaning `IS NULL`. The table and the columns go through the connection's grammar, so a table prefix applies as
     * to every other query. `$whereNot` leaves out the rows whose column holds the value (a record whose own new path
     * already starts with its old one). Returns the number of rows moved.
     *
     * @param  array<string, string|int|null>  $where
     * @param  array<string, string|int>  $whereNot
     */
    public static function replace(Connection $connection, string $table, string $oldPath, string $newPath, array $where = [], ?string $updatedAt = 'updated_at', array $whereNot = []): int
    {
        $grammar = $connection->getQueryGrammar();
        $set = [$grammar->wrap('path').' = '.self::swap($connection, $oldPath)];
        $bindings = [$newPath];

        if ($updatedAt !== null) {
            $set[] = $grammar->wrap($updatedAt).' = ?';
            $bindings[] = now();
        }

        $conditions = [];

        foreach ($where as $column => $value) {
            if ($value === null) {
                $conditions[] = $grammar->wrap($column).' IS NULL';
            } else {
                $conditions[] = $grammar->wrap($column).' = ?';
                $bindings[] = $value;
            }
        }

        foreach ($whereNot as $column => $value) {
            $conditions[] = $grammar->wrap($column).' <> ?';
            $bindings[] = $value;
        }

        $conditions[] = $grammar->wrap('path').' LIKE ?';
        $bindings[] = $oldPath.'/%';

        return $connection->update(
            'UPDATE '.$grammar->wrapTable($table).' SET '.implode(', ', $set).' WHERE '.implode(' AND ', $conditions),
            $bindings,
        );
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
