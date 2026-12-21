{{--
    A table of records outside a list: any query a page with a view of its own reads with
    `WithRecordTable::tableRecords()` (a page's default view draws its `table()` with `partials/admin/lists/table`, for
    its row actions). The same card, header, rows, pagination and empty state as a resource's list
    (`partials/admin/lists/records`, which both draw), without the checkbox column and the "⋮" menu; the `toolbar`
    slot (a page's filters) stands above it where a list has its search and filters.

    `columns`: Column definitions or TableColumn entries, `records`: a paginator, `sort-by` and `direction`: the sort
    the table is drawn with; optional `filtered` (the empty state offers to clear the filters), `empty-heading`,
    `empty-text` and `empty-icon`.
--}}
@props([
    'columns',
    'records',
    'sortBy' => '',
    'direction' => '',
    'filtered' => false,
    'emptyHeading' => null,
    'emptyText' => null,
    'emptyIcon' => null,
])

<div {{ $attributes->class('space-y-4') }} data-test="list-table">
    @if (isset($toolbar) && $toolbar->isNotEmpty())
        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            {{ $toolbar }}
        </div>
    @endif

    @include('hata::partials.admin.lists.records', [
        'columns' => \Hata\Tables\Columns\Column::forTable($columns),
        'records' => $records,
        'context' => null,
        'sortBy' => $sortBy,
        'direction' => $direction === 'desc' ? 'desc' : 'asc',
        'selectable' => false,
        'hasRecordActions' => false,
        'rowUrl' => null,
        'filtered' => $filtered,
        'emptyIcon' => $emptyIcon ?? ($filtered ? 'magnifying-glass' : 'inbox'),
        'emptyHeading' => $emptyHeading ?? ($filtered ? __('hata::resources.list.no_results.title') : __('hata::resources.table.empty.title')),
        'emptyText' => $emptyText ?? ($filtered ? __('hata::resources.list.no_results.description') : __('hata::resources.table.empty.description')),
    ])
</div>
