{{--
    The table of a list of records, in a card: the header from the columns (sortable ones call the page's `sortBy`),
    a row per record with the first column linked, the "⋮" menu of the registered row actions, the checkbox column,
    select-all and the bulk bar (when `$selectable`), the confirmations of registered actions, pagination, and the
    empty state when there is no record. Needs the HasListExtensions trait.

    Variables: `columns` (list of TableColumn), `records` (a paginator), `context` (the ListContext), `sortBy` and
    `direction` (the active sort), `selectable` (bool), `rowUrl` (Closure(Model): ?string, the first column's link),
    `emptyHeading`, `emptyText`; optional `searchable` (a search field bound to the page's `search`), `rowLabel`
    (Closure(Model): string, names a row's checkbox), `emptyIcon` and `filtered` (the empty state offers to clear the
    search and filters). The registered filters stand beside the search field.
--}}
@php
    $checkbox = 'size-4 cursor-pointer rounded accent-zinc-800 dark:accent-white';
    $hasRowActions = $this->listRowActions !== [];
@endphp

<div @if ($selectable) x-data="{
        pageIds() { return [...$el.querySelectorAll('[data-row-check]')].map((box) => box.value) },
        allPicked() { const ids = this.pageIds(); return ids.length > 0 && ids.every((id) => $wire.selected.includes(id)) },
        pickAll(on) { $wire.selected = on ? this.pageIds() : [] },
    }" @endif class="space-y-4" data-test="list-table">
    @if (($searchable ?? false) || $this->listFilters !== [])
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
        </div>
    @endif

    @if ($records->isEmpty())
        <x-hata::admin.empty-state :icon="$emptyIcon ?? 'inbox'" :heading="$emptyHeading" :description="$emptyText" data-test="list-empty">
            @if ($filtered ?? false)
                <flux:button size="sm" class="mt-4" wire:click="clearFilters">{{ __('hata::resources.list.no_results.clear') }}</flux:button>
            @endif
        </x-hata::admin.empty-state>
    @else
        <div class="rounded-xl border border-zinc-200 bg-white px-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40">
            <flux:table :paginate="$records" pagination:class="pb-3">
                <flux:table.columns>
                    @if ($selectable)
                        <flux:table.column class="w-8">
                            <input type="checkbox" class="{{ $checkbox }}" x-bind:checked="allPicked()" x-on:change="pickAll($event.target.checked)" aria-label="{{ __('hata::resources.list.select_all') }}" data-test="select-all" />
                        </flux:table.column>
                    @endif
                    @foreach ($columns as $column)
                        @include('hata::partials.admin.lists.column-header', ['column' => $column, 'sortBy' => $sortBy, 'direction' => $direction, 'sortAction' => 'sortBy'])
                    @endforeach
                    @if ($hasRowActions)
                        <flux:table.column align="end"><span class="sr-only">{{ __('hata::common.actions.more') }}</span></flux:table.column>
                    @endif
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($records as $record)
                        <flux:table.row :key="$record->getKey()" data-test="list-row-{{ $record->getKey() }}">
                            @if ($selectable)
                                <flux:table.cell class="w-8">
                                    <input type="checkbox" class="{{ $checkbox }}" value="{{ $record->getKey() }}" x-model="$wire.selected" data-row-check aria-label="{{ __('hata::common.bulk.select', ['title' => isset($rowLabel) ? $rowLabel($record) : '#'.$record->getKey()]) }}" data-test="select-record-{{ $record->getKey() }}" />
                                </flux:table.cell>
                            @endif
                            @foreach ($columns as $column)
                                @include('hata::partials.admin.lists.column-cell', ['column' => $column, 'record' => $record, 'context' => $context, 'cellUrl' => $loop->first ? $rowUrl($record) : null, 'cellPlaceholder' => '—'])
                            @endforeach
                            @if ($hasRowActions)
                                <flux:table.cell align="end">
                                    <x-hata::admin.row-actions data-test="record-actions-{{ $record->getKey() }}">
                                        @include('hata::partials.admin.lists.row-actions', ['record' => $record, 'context' => $context, 'hasOwn' => false])
                                    </x-hata::admin.row-actions>
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        @if ($selectable)
            <div x-cloak x-show="$wire.selected.length > 0" class="sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-2.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900" data-test="bulk-bar">
                <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('hata::common.bulk.selected') }} <span class="tabular-nums" x-text="$wire.selected.length"></span></span>

                <div class="flex flex-wrap items-center gap-2 sm:ms-auto">
                    @include('hata::partials.admin.lists.bulk-actions')
                    <flux:button size="sm" variant="ghost" x-on:click="$wire.selected = []">{{ __('hata::common.bulk.clear') }}</flux:button>
                </div>
            </div>
        @endif
    @endif

    @include('hata::partials.admin.lists.action-confirm')
</div>
