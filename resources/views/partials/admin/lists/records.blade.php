{{--
    The records of a list or a table in their card: the header from the columns (a sortable one calls the page's
    `sortBy`), a row per record, pagination, or the empty state when there is none. Shared by the lists of records
    (`partials/admin/lists/table`, with the checkbox column and the "⋮" menu) and the tables of pages
    (`<x-hata::admin.table>`, without them), so the two cannot drift apart.

    Variables: `columns` (list of TableColumn), `records` (a paginator), `context` (the ListContext or null),
    `sortBy`, `direction`, `selectable`, `hasRowActions`, `checkbox` (the checkboxes' classes, when selectable),
    `rowUrl` (Closure(Model): ?string or null), `emptyHeading`, `emptyText`; optional `emptyIcon`, `filtered`,
    `rowLabel`, `rowBelow` (a view drawn under the first column's value with `record` and `context`: a translatable
    resource's chips). The checkboxes and the "⋮" menu read the Livewire page (`$this`), so they are drawn only in a list.
--}}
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
                        <input type="checkbox" class="{{ $checkbox }}" x-bind:checked="allPicked()" x-effect="$el.indeterminate = somePicked()" x-on:change="pickAll($event.target.checked)" aria-label="{{ __('hata::resources.list.select_all') }}" data-test="select-all" />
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
                            @include('hata::partials.admin.lists.column-cell', ['column' => $column, 'record' => $record, 'context' => $context, 'cellUrl' => $loop->first && $rowUrl !== null ? $rowUrl($record) : null, 'cellPlaceholder' => '—', 'cellBelow' => $loop->first ? ($rowBelow ?? null) : null])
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
@endif
