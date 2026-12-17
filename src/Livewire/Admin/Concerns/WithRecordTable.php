<?php

namespace Hata\Livewire\Admin\Concerns;

use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * A table of records on a Livewire page, drawn with `<x-hata::admin.table>` (`HandlesRecordTable`), its sort and page
 * kept in the address (`?sort=`, `?dir=`, `?page=`). `Hata\Pages\Page` uses it for its `table()`; a page with a query
 * of its own calls `tableRecords()`:
 *
 *     $records = $this->tableRecords(Order::query()->where('status', 'new'), $columns);
 *
 * The cost is the query's page, its count and one query per eager-loaded relation, whatever the number of rows.
 * Records from an array (`Page::records()`) go through `tableRecordsFrom()`: no query, only the page's rows wrapped.
 */
trait WithRecordTable
{
    use HandlesRecordTable;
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

    protected function chosenSortColumn(): string
    {
        return $this->sort;
    }

    protected function chosenSortDirection(): string
    {
        return $this->dir;
    }

    protected function chooseSort(string $column, string $direction): void
    {
        $this->sort = $column;
        $this->dir = $direction;
    }
}
