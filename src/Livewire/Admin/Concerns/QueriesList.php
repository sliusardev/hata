<?php

namespace Hata\Livewire\Admin\Concerns;

use Closure;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * What a list reads: the columns the signed-in user sees with their eager loads and sorts, and the filters that narrow
 * its query. Nothing here needs a component, so an export (`Hata\Exports`) builds the very query the page shows; what a
 * component adds (the selection, the actions) is `HasListExtensions`. The three lists are read as properties: Livewire
 * keeps them for the request, `ResourceListQuery` for itself.
 *
 * @property-read list<TableColumn> $listColumns
 * @property-read list<TableFilter> $listFilters
 * @property-read array<string, array<array-key, string>> $listFilterOptions
 */
trait QueriesList
{
    /**
     * The chosen value of each registered filter, by key (`?filter[key]=value`).
     *
     * @var array<string, mixed>
     */
    #[Url(as: 'filter', except: [])]
    public array $filters = [];

    abstract protected function listContext(): ListContext;

    /**
     * The list's own query for one record: everything that scopes the list for the current view (the type, the
     * language filter, the tab; the users list, all users), and nothing that only narrows it (search, filters). It is
     * the security boundary of its actions: an id outside it runs nothing (a danger toast, `actionRecordGone()`).
     *
     * @return Builder<*>
     */
    abstract protected function recordQuery(): Builder;

    /**
     * @return list<TableColumn>
     */
    #[Computed]
    public function listColumns(): array
    {
        return app(TableColumns::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * Adds every visible column's eager loads to the page's query, once; with `$only`, that column's (its sort may need them).
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function applyColumnLoads(Builder $query, ?string $only = null): Builder
    {
        foreach ($this->listColumns as $column) {
            if ($only !== null && $column->key !== $only) {
                continue;
            }

            if ($column->with instanceof Closure) {
                ($column->with)($query);
            } elseif ($column->with !== []) {
                $query->with($column->with);
            }
        }

        return $query;
    }

    /**
     * The sort of a visible, sortable column, or null.
     */
    protected function registeredSort(string $key): ?Closure
    {
        foreach ($this->listColumns as $column) {
            if ($column->key === $key) {
                return $column->sort;
            }
        }

        return null;
    }

    /**
     * @return list<TableFilter>
     */
    #[Computed]
    public function listFilters(): array
    {
        return app(TableFilters::class)->for(Auth::user(), $this->listContext());
    }

    /**
     * The options of every visible filter, by filter key; each filter's closure runs once per render.
     *
     * @return array<string, array<array-key, string>>
     */
    #[Computed]
    public function listFilterOptions(): array
    {
        $context = $this->listContext();
        $options = [];

        foreach ($this->listFilters as $filter) {
            $options[$filter->key] = ($filter->options)($context);
        }

        return $options;
    }

    /**
     * The value of every visible filter that holds one of its options, by filter key. The one rule for what narrows
     * the list: `applyFilters()` applies these, and only these make the list filtered (`hasListFilterValue()`), so a
     * forged, unknown or hidden key, or a value that is not an option, counts for nothing.
     *
     * @return array<string, string>
     */
    protected function activeListFilters(): array
    {
        $active = [];

        foreach ($this->listFilters as $filter) {
            $value = $this->filters[$filter->key] ?? '';

            if (is_string($value) && $value !== '' && array_key_exists($value, $this->listFilterOptions[$filter->key])) {
                $active[$filter->key] = $value;
            }
        }

        return $active;
    }

    /**
     * Narrows the page's query by every visible filter whose value is one of its options; with `$rows` false, not by
     * those that narrow the rows shown only (`TableFilter::$rowsOnly`: for the tabs' counts and "Empty the trash").
     *
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function applyFilters(Builder $query, bool $rows = true): Builder
    {
        $filters = [];

        foreach ($this->listFilters as $filter) {
            $filters[$filter->key] = $filter;
        }

        foreach ($this->activeListFilters() as $key => $value) {
            if ($rows || ! $filters[$key]->rowsOnly) {
                ($filters[$key]->apply)($query, $value);
            }
        }

        return $query;
    }
}
