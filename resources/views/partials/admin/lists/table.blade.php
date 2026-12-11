{{--
    The table of a list of records, in a card: the header from the columns (sortable ones call the page's `sortBy`),
    a row per record with the first column linked, the "⋮" menu of the registered row actions, the checkbox column,
    select-all and the bulk bar (when `$selectable`), the confirmations of registered actions, pagination, and the
    empty state when there is no record. Needs the HasListExtensions trait.

    Variables: `columns` (list of TableColumn), `records` (a paginator), `context` (the ListContext), `sortBy` and
    `direction` (the active sort), `selectable` (bool), `rowUrl` (Closure(Model): ?string, the first column's link),
    `emptyHeading`, `emptyText`; optional `searchable` (a search field bound to the page's `search`), `rowLabel`
    (Closure(Model): string, names a row's checkbox), `emptyIcon` and `filtered` (the empty state offers to clear the
    search and filters), `rowBelow` (a view under the first column's value: a translatable resource's chips),
    `emptyTrash` (a resource's Trash tab: "Empty the trash" at the end of the search row, calling
    the page's `confirmEmptyTrash`), `recordClasses` (Closure(Model): string|array|null, a row's own classes), `grid`
    (the card grid, not drawn yet). A Hata page and a resource's list draw it as `{{ $this->table }}` (`Hata\Tables\TableView`,
    which passes these); the users' and the content lists include it with them. The registered filters stand beside the search field. The card itself (header, rows,
    pagination, empty state) is `partials/admin/lists/records`, which `<x-hata::admin.table>` draws too.
--}}
@php
    $checkbox = 'hata-checkbox';
    $hasRowActions = $this->listRowActions !== [];
@endphp

<div @if ($selectable) x-data="{
        pageIds() { return [...$el.querySelectorAll('[data-row-check]')].map((box) => box.value) },
        allPicked() { const ids = this.pageIds(); return ids.length > 0 && ids.every((id) => $wire.selected.includes(id)) },
        somePicked() { const ids = this.pageIds(); return ids.some((id) => $wire.selected.includes(id)) && ! this.allPicked() },
        pickAll(on) { $wire.selected = on ? this.pageIds() : [] },
    }" @endif class="space-y-4" data-test="list-table">
    @if (($searchable ?? false) || $this->listFilters !== [] || ($emptyTrash ?? false))
        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            @if ($searchable ?? false)
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    icon="magnifying-glass"
                    :placeholder="__('hata::resources.list.search')"
                    :aria-label="__('hata::resources.list.search')"
                    maxlength="200"
                    clearable
                    class="sm:max-w-xs"
                    data-test="list-search"
                />
            @endif

            @include('hata::partials.admin.lists.filters')

            @if ($emptyTrash ?? false)
                <flux:button variant="danger" size="sm" icon="trash" wire:click="confirmEmptyTrash" class="sm:ms-auto" data-test="empty-trash">
                    {{ __('hata::resources.trash.empty') }}
                </flux:button>
            @endif
        </div>
    @endif

    @include('hata::partials.admin.lists.records', ['checkbox' => $checkbox, 'hasRowActions' => $hasRowActions])

    @if ($selectable && $records->isNotEmpty())
        <div x-cloak x-show="$wire.selected.length > 0" class="sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-2.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900" data-test="bulk-bar">
            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('hata::common.bulk.selected') }} <span class="tabular-nums" x-text="$wire.selected.length"></span></span>

            <div class="flex flex-wrap items-center gap-2 sm:ms-auto">
                @include('hata::partials.admin.lists.bulk-actions')
                <flux:button size="sm" variant="ghost" x-on:click="$wire.selected = []">{{ __('hata::common.bulk.clear') }}</flux:button>
            </div>
        </div>
    @endif

    @include('hata::partials.admin.lists.action-confirm')
</div>
