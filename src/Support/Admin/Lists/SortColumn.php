<?php

namespace Hata\Support\Admin\Lists;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The name a table orders its query by. A column of the model's table is qualified by the table (`machines.name`), so
 * a join cannot make it ambiguous; a name the query's select list gives a value of its own is left bare, so an alias
 * (`count(*) as total`, `strftime(…) as month`, `maker_id as maker`) or a raw select that is the bare name sorts by
 * what the query selects. So does every name of a union, whose order can name only the result's columns. It reads the
 * select list only: no schema query.
 */
final class SortColumn
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function for(Builder $query, string $name): string
    {
        $base = $query->getQuery();

        if (! empty($base->unions) || in_array($name, self::selected($query)['own'], true)) {
            return $name;
        }

        return $query->getModel()->qualifyColumn($name);
    }

    /**
     * Whether a default sort by the name can order the query. A query that is grouped, `distinct` or a union can be
     * ordered only by what it selects or groups by (PostgreSQL, and MySQL with ONLY_FULL_GROUP_BY, refuse the rest),
     * so there the name must be selected (as a column of the model's table, an alias or a bare raw select; `*` and
     * `<table>.*` select every column of the model's table) or grouped by; any other query takes any column.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function fitsDefault(Builder $query, string $name): bool
    {
        $base = $query->getQuery();

        if (empty($base->groups) && $base->distinct === false && empty($base->unions)) {
            return true;
        }

        $selected = self::selected($query);
        $table = $query->getModel()->getTable();

        if ($selected['all'] || in_array($name, $selected['own'], true) || in_array($name, $selected['columns'], true)) {
            return true;
        }

        if ($base->columns === null && empty($base->groups)) {
            return true;
        }

        foreach ($base->groups ?? [] as $group) {
            if (is_string($group) && in_array($group, [$name, "{$table}.{$name}"], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The names the select list gives values of their own (`own`: aliases and bare raw selects), the plain columns of
     * the model's table it selects under their own names (`columns`: `name`, `machines.name`; another table's
     * `makers.name` is not one of them) and whether it selects every column of the model's table (`all`: `*` or
     * `machines.*`).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return array{own: list<string>, columns: list<string>, all: bool}
     */
    private static function selected(Builder $query): array
    {
        $base = $query->getQuery();
        $table = $query->getModel()->getTable();
        $own = [];
        $columns = [];
        $all = false;

        foreach ($base->columns ?? [] as $column) {
            if ($column instanceof Expression) {
                $sql = trim((string) $column->getValue($base->getGrammar()));

                if (preg_match('/\s+as\s+[`"\[]?([A-Za-z_][A-Za-z0-9_]*)[`"\]]?\z/i', $sql, $match) === 1
                    || preg_match('/\A[`"\[]?([A-Za-z_][A-Za-z0-9_]*)[`"\]]?\z/', $sql, $match) === 1) {
                    $own[] = $match[1];
                }

                continue;
            }

            if (preg_match('/\s+as\s+([A-Za-z_][A-Za-z0-9_]*)\z/i', $column, $match) === 1) {
                $own[] = $match[1];
            } elseif (in_array($column, ['*', "{$table}.*"], true)) {
                $all = true;
            } elseif (! str_contains($column, '.')) {
                $columns[] = $column;
            } elseif (str_starts_with($column, "{$table}.") && ! str_ends_with($column, '*')) {
                $columns[] = substr($column, strlen($table) + 1);
            }
        }

        return ['own' => $own, 'columns' => $columns, 'all' => $all];
    }
}
