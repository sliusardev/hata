<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Resources\Tables\Column;
use Hata\Support\Admin\Lists\SortColumn;
use Hata\Support\Admin\Lists\TableColumn;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * A table of records on a Livewire page, drawn with `<x-hata::admin.table>`: the sort kept in the address, a page of
 * records with the columns' eager loads, and the chosen sort applied only when it names a sortable column of the
 * table (anything else in the address or a forged `sortBy()` falls back to the default order). `Hata\Pages\Page`
 * uses it for its `table()`; a page with a query of its own calls `tableRecords()`:
 *
 *     $records = $this->tableRecords(Order::query()->where('status', 'new'), $columns);
 *
 * The cost is the query's page, its count and one query per eager-loaded relation, whatever the number of rows.
 */
trait WithRecordTable
{
    use WithPagination;

    /**
     * The key of the column the table is sorted by; empty for the default order.
     */
    #[Url(except: '')]
    public string $sort = '';

    /**
     * `asc` or `desc`; anything else is ascending.
     */
    #[Url(except: '')]
    public string $dir = '';

    /**
     * Whether the last `tableRecords()` of this request applied its default sort (null before any): a default sort
     * the query cannot take is left out, and the header then shows no sort. Not a public property: never in the state.
     */
    private ?bool $tableDefaultApplied = null;

    /**
     * Sorts by a column, ascending first; the same column again flips the direction, and so does the column the
     * table is sorted by while no sort is chosen (`tableDefaultSort()`). Whether the key is a sortable column is
     * decided where the records are read, which ignores any other.
     */
    public function sortBy(string $key): void
    {
        $default = $this->tableDefaultSort();

        if ($this->sort === $key) {
            $this->dir = $this->dir === 'desc' ? 'asc' : 'desc';
        } elseif ($this->sort === '' && $default !== null && $default[0] === $key) {
            $this->sort = $key;
            $this->dir = $default[1] === 'desc' ? 'asc' : 'desc';
        } else {
            $this->sort = $key;
            $this->dir = 'asc';
        }

        $this->resetPage();
    }

    /**
     * The order the table is drawn in while no sort is chosen, [column, direction], or null for the query's own;
     * `tableRecords()` and `tableSort()` use it when they are given none. `Page` answers its `defaultSort()`.
     *
     * @return array{0: string, 1: string}|null
     */
    public function tableDefaultSort(): ?array
    {
        return null;
    }

    /**
     * A page of the query's records with the columns' eager loads (`maker.name` loads `maker`, a count its
     * `withCount`, an image its media in one query), sorted by the chosen sortable column, else by `$defaultSort`
     * (a column of the query's model and a direction), else in the query's own order, which then only breaks ties;
     * the model's key breaks the ties that are left.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<Column|TableColumn>  $columns
     * @param  array{0: string, 1: string}|null  $defaultSort
     * @return LengthAwarePaginator<int, TModel>
     */
    public function tableRecords(Builder $query, array $columns, int $perPage = 25, ?array $defaultSort = null): LengthAwarePaginator
    {
        $defaultSort ??= $this->tableDefaultSort();
        $chosen = null;

        foreach (Column::forTable($columns) as $column) {
            if ($column->with instanceof Closure) {
                ($column->with)($query);
            } elseif ($column->with !== []) {
                $query->with($column->with);
            }

            if ($column->sort !== null && $column->key === $this->sort) {
                $chosen = $column->sort;
            }
        }

        // a union's order is its result's (`unionOrders`): the chosen or default sort goes before the query's own
        $base = $query->getQuery();
        $union = ! empty($base->unions);
        $own = ($union ? $base->unionOrders : $base->orders) ?? [];
        $union ? $base->unionOrders = [] : $base->orders = [];

        $this->tableDefaultApplied = false;

        if ($chosen !== null) {
            $chosen($query, $this->dir === 'desc' ? 'desc' : 'asc');
        } elseif ($defaultSort !== null && SortColumn::fitsDefault($query, $defaultSort[0])) {
            $query->orderBy(SortColumn::for($query, $defaultSort[0]), $defaultSort[1] === 'desc' ? 'desc' : 'asc');
            $this->tableDefaultApplied = true;
        }

        if ($union) {
            $base->unionOrders = [...$base->unionOrders, ...$own];
        } else {
            $base->orders = [...($base->orders ?? []), ...$own];
        }
        $this->breakTiesByKey($query, $chosen !== null ? $this->dir : ($defaultSort[1] ?? 'asc'));

        return $query->paginate($perPage);
    }

    /**
     * Orders by the model's key last, unless the query orders by it already, so rows that tie on the sort keep one
     * order and a page neither repeats nor skips a row of the one before. A query the key cannot be added to keeps
     * its own order: one that is grouped, distinct or a union, or that selects columns without the key (PostgreSQL,
     * and MySQL with ONLY_FULL_GROUP_BY, refuse to order such a query by a column it does not select or group by).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function breakTiesByKey(Builder $query, string $direction): void
    {
        $model = $query->getModel();
        $keys = [$model->getKeyName(), $model->getQualifiedKeyName()];
        $base = $query->getQuery();

        if (! empty($base->groups) || $base->distinct !== false || ! empty($base->unions) || ! $this->selectsKey($base->columns, $keys, $model->getTable())) {
            return;
        }

        foreach ($base->orders ?? [] as $order) {
            if (in_array($order['column'] ?? null, $keys, true)) {
                return;
            }
        }

        $query->orderBy($model->getQualifiedKeyName(), $direction === 'desc' ? 'desc' : 'asc');
    }

    /**
     * Whether a select list holds the key: no list (every column), `*`, the table's `*` or the key itself.
     *
     * @param  array<mixed>|null  $columns
     * @param  list<string>  $keys
     */
    private function selectsKey(?array $columns, array $keys, string $table): bool
    {
        if ($columns === null) {
            return true;
        }

        foreach ($columns as $column) {
            if (is_string($column) && in_array($column, ['*', "{$table}.*", ...$keys], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sort the table is drawn with, for its header: the chosen sortable column, else `$defaultSort`, else none.
     * Called after `tableRecords()` (as the page's view does), it shows the default sort only when that call applied
     * it: a grouped or distinct query that does not select the column keeps its own order, and no arrow.
     *
     * @param  list<Column|TableColumn>  $columns
     * @param  array{0: string, 1: string}|null  $defaultSort
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    public function tableSort(array $columns, ?array $defaultSort = null): array
    {
        $defaultSort ??= $this->tableDefaultSort();
        foreach (Column::forTable($columns) as $column) {
            if ($column->sort !== null && $column->key === $this->sort) {
                return [$this->sort, $this->dir === 'desc' ? 'desc' : 'asc'];
            }
        }

        return $defaultSort === null || $this->tableDefaultApplied === false ? ['', 'asc'] : [$defaultSort[0], $defaultSort[1] === 'desc' ? 'desc' : 'asc'];
    }
}
