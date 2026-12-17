<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Support\Admin\Lists\SortColumn;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Tables\Columns\Column;
use Hata\Tables\Record;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use LogicException;

/**
 * What a table of records does on a Livewire component, whoever keeps its sort (`WithRecordTable`: a page, in the
 * address; `Hata\Widgets\TableWidget`: a widget, in its own state): a page of records with the columns' eager loads,
 * and the chosen sort applied only when it names a sortable column of the table (anything else in the address or a
 * forged `sortBy()` falls back to the default order). The component answers the chosen column and direction
 * (`chosenSortColumn()`, `chosenSortDirection()`) and keeps a new choice (`chooseSort()`); it uses `WithPagination`,
 * which gives `getPage()` and `resetPage()`.
 *
 * The cost is the query's page, its count and one query per eager-loaded relation, whatever the number of rows
 * (`tableRecords()`), or the query alone, with no count (`tableRecordsAll()`). Records from an array go through
 * `tableRecordsFrom()`: no query, only the page's rows wrapped.
 */
trait HandlesRecordTable
{
    /**
     * Whether the last `tableRecords()` of this request applied its default sort (null before any): a default sort
     * the query cannot take is left out, and the header then shows no sort. Not a public property: never in the state.
     */
    private ?bool $tableDefaultApplied = null;

    /**
     * The key of the column the table is sorted by; empty for the default order.
     */
    abstract protected function chosenSortColumn(): string;

    /**
     * `asc` or `desc`; anything else is ascending.
     */
    abstract protected function chosenSortDirection(): string;

    /**
     * Keeps a chosen column and direction.
     */
    abstract protected function chooseSort(string $column, string $direction): void;

    /**
     * The current page (Livewire's `WithPagination`, which the component uses).
     *
     * @param  string  $pageName
     * @return int
     */
    abstract public function getPage($pageName = 'page');

    /**
     * Back to the first page (Livewire's `WithPagination`).
     *
     * @param  string  $pageName
     * @return void
     */
    abstract public function resetPage($pageName = 'page');

    /**
     * Sorts by a column, ascending first; the same column again flips the direction, and so does the column the
     * table is sorted by while no sort is chosen (`tableDefaultSort()`). Whether the key is a sortable column is
     * decided where the records are read, which ignores any other.
     */
    public function sortBy(string $key): void
    {
        $default = $this->tableDefaultSort();
        $sort = $this->chosenSortColumn();

        if ($sort === $key) {
            $this->chooseSort($key, $this->chosenSortDirection() === 'desc' ? 'asc' : 'desc');
        } elseif ($sort === '' && $default !== null && $default[0] === $key) {
            $this->chooseSort($key, $default[1] === 'desc' ? 'asc' : 'desc');
        } else {
            $this->chooseSort($key, 'asc');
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
        return $this->sortedTableQuery($query, $columns, $defaultSort)->paginate($perPage);
    }

    /**
     * Every record of the query, loaded and sorted as by `tableRecords()`, as one page: the query alone, with no count
     * (a query that limits itself, such as the latest few).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<Column|TableColumn>  $columns
     * @param  array{0: string, 1: string}|null  $defaultSort
     * @return LengthAwarePaginator<int, TModel>
     */
    public function tableRecordsAll(Builder $query, array $columns, ?array $defaultSort = null): LengthAwarePaginator
    {
        $records = $this->sortedTableQuery($query, $columns, $defaultSort)->get();

        /** @var Paginator<int, TModel> $paginator */
        $paginator = new Paginator($records, $records->count(), max(1, $records->count()), 1, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);

        return $paginator;
    }

    /**
     * The query with the columns' eager loads and the table's order (`tableRecords()`).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<Column|TableColumn>  $columns
     * @param  array{0: string, 1: string}|null  $defaultSort
     * @return Builder<TModel>
     */
    private function sortedTableQuery(Builder $query, array $columns, ?array $defaultSort): Builder
    {
        $defaultSort ??= $this->tableDefaultSort();
        $sort = $this->chosenSortColumn();
        $direction = $this->chosenSortDirection() === 'desc' ? 'desc' : 'asc';
        $chosen = null;

        foreach (Column::forTable($columns) as $column) {
            if ($column->with instanceof Closure) {
                ($column->with)($query);
            } elseif ($column->with !== []) {
                $query->with($column->with);
            }

            if ($column->sort !== null && $column->key === $sort) {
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
            $chosen($query, $direction);
        } elseif ($defaultSort !== null && SortColumn::fitsDefault($query, $defaultSort[0])) {
            $query->orderBy(SortColumn::for($query, $defaultSort[0]), $defaultSort[1] === 'desc' ? 'desc' : 'asc');
            $this->tableDefaultApplied = true;
        }

        if ($union) {
            $base->unionOrders = [...$base->unionOrders, ...$own];
        } else {
            $base->orders = [...($base->orders ?? []), ...$own];
        }
        $this->breakTiesByKey($query, $chosen !== null ? $direction : ($defaultSort[1] ?? 'asc'));

        return $query;
    }

    /**
     * A page of records from an array (`Hata\Pages\Page::records()`), keyed by the record's key: the rows each active
     * filter keeps (`TableFilter::$applyToCollection`, with its value), sorted by the chosen sortable column's raw
     * value, else by `$defaultSort`'s, else left in the array's order (nulls last, ties broken by the key in the
     * sort's direction, as the database tie-breaker does), then the current page sliced; only that page's rows are
     * wrapped in `$recordClass` (`Record::fromArrays()`). No query; the page past the last is empty, as a query's is.
     *
     * @param  array<array-key, array<string, mixed>>|Collection<array-key, array<string, mixed>>  $rows
     * @param  list<Column|TableColumn>  $columns
     * @param  array{0: string, 1: string}|null  $defaultSort
     * @param  list<array{0: TableFilter, 1: string}>  $activeFilters
     * @param  class-string<Record>  $recordClass
     * @return LengthAwarePaginator<int, Model>
     *
     * @throws LogicException when an active filter cannot narrow an array (a relation filter, a module's own query filter)
     */
    public function tableRecordsFrom(array|Collection $rows, array $columns, int $perPage, ?array $defaultSort, array $activeFilters, string $recordClass = Record::class): LengthAwarePaginator
    {
        $rows = $rows instanceof Collection ? $rows->all() : $rows;

        foreach ($activeFilters as [$filter, $value]) {
            $keeps = $filter->applyToCollection ?? throw new LogicException("The filter [{$filter->key}] cannot narrow a table of array records: it has no applyToCollection.");
            $rows = array_filter($rows, fn (array $row): bool => $keeps($row, $value));
        }

        $sortBy = null;
        $sort = $this->chosenSortColumn();

        foreach (Column::forTable($columns) as $column) {
            if ($column->sort !== null && $column->key === $sort) {
                $sortBy = [$column->key, $this->chosenSortDirection() === 'desc' ? 'desc' : 'asc'];
            }
        }

        $this->tableDefaultApplied = $sortBy === null && $defaultSort !== null;
        $sortBy ??= $defaultSort;
        $keys = array_keys($rows);

        if ($sortBy !== null) {
            [$attribute, $direction] = $sortBy;
            $sign = $direction === 'desc' ? -1 : 1;

            usort($keys, function (int|string $a, int|string $b) use ($rows, $attribute, $sign): int {
                $left = data_get($rows[$a], $attribute);
                $right = data_get($rows[$b], $attribute);

                if ($left === null || $right === null) {
                    $nulls = ($left === null) <=> ($right === null);

                    if ($nulls !== 0) {
                        return $nulls;
                    }
                }

                return $sign * (($left <=> $right) ?: ($a <=> $b));
            });
        }

        $page = max(1, $this->getPage());
        $slice = [];

        foreach (array_slice($keys, ($page - 1) * $perPage, $perPage) as $key) {
            $slice[$key] = $rows[$key];
        }

        /** @var Paginator<int, Model> $paginator */
        $paginator = new Paginator(Record::fromArrays($slice, $recordClass), count($keys), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);

        return $paginator;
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
        $sort = $this->chosenSortColumn();

        foreach (Column::forTable($columns) as $column) {
            if ($column->sort !== null && $column->key === $sort) {
                return [$sort, $this->chosenSortDirection() === 'desc' ? 'desc' : 'asc'];
            }
        }

        return $defaultSort === null || $this->tableDefaultApplied === false ? ['', 'asc'] : [$defaultSort[0], $defaultSort[1] === 'desc' ? 'desc' : 'asc'];
    }
}
