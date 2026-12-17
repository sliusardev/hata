{{--
    The records of a list or a table in their card: the header from the columns (a sortable one calls the page's
    `sortBy`), a row per record, pagination, or the empty state when there is none. Shared by the lists of records
    (`partials/admin/lists/table`, with the checkbox column and the row actions: a resource's list and a Hata page's
    default view) and the tables of a page's own view (`<x-hata::admin.table>`, without them), so they cannot drift
    apart.

    Variables: `columns` (list of TableColumn), `records` (a paginator), `context` (the ListContext or null),
    `sortBy`, `direction`, `selectable`, `hasRowActions`, `checkbox` (the checkboxes' classes, when selectable),
    `rowUrl` (Closure(Model): ?string or null), `emptyHeading`, `emptyText`; optional `emptyIcon`, `filtered`,
    `rowLabel`, `rowBelow` (a view drawn under the first column's value with `record` and `context`: a translatable
    resource's chips), `recordClasses` (Closure(Model): string|array|null, a row's own classes: `recordClasses()`),
    `depths` (a tree's depth per record key: the first column indented, `data-depth` on it), `emptyActions` (an
    Htmlable drawn in the empty state: a group's create control), `framed` (false: no card of their own, inside one
    already there: a table widget's; the rows and the empty state flush with it). The checkboxes, the inline row actions (`partials/admin/lists/inline-actions`, before the "⋮") and
    the "⋮" menu read the Livewire page (`$this`), so they are drawn only in a list.
--}}
@php
    $inlineRowActions = $hasRowActions ? array_values(array_filter($this->listRowActions, fn ($action): bool => $action->isInline())) : [];
    $hasMenuRowActions = $hasRowActions && count($inlineRowActions) < count($this->listRowActions);
    $framed ??= true;
    // the columns flow when the first is plain text (partials/admin/lists/column-cell, "Widths"): a column that draws
    // markup on any row of the page does not; an empty or a number does not decide it, so one list lays out the same
    // on every page. The first column's plain values are read once here and handed to its cells.
    $flowFirst = $columns[0] ?? null;
    $firstValues = [];
    $cellFlow = $flowFirst !== null && $flowFirst->value instanceof \Closure && ! $flowFirst->wrap && $flowFirst->lineClamp === null;

    if ($cellFlow) {
        // by position: a grouped query's rows have no key; the scan stops at the first markup, which its cell draws
        foreach ($records as $flowRecord) {
            $flowValue = ($flowFirst->value)($flowRecord, $context);

            if ($flowValue instanceof \Illuminate\Contracts\Support\Htmlable || ! ($flowValue === null || is_scalar($flowValue) || $flowValue instanceof \Stringable)) {
                $cellFlow = false;
                $firstValues = [];

                break;
            }

            // plain values only (a Stringable cast once): a view is drawn by its cell, in the cell's own render
            $firstValues[] = [$flowValue instanceof \Stringable ? (string) $flowValue : $flowValue];
        }
    }
@endphp
@if ($records->isEmpty())
    <x-hata::admin.empty-state :icon="$emptyIcon ?? 'inbox'" :heading="$emptyHeading" :description="$emptyText" :class="$framed ? null : 'border-0! py-8!'" data-test="list-empty">
        @if ($filtered ?? false)
            <flux:button size="sm" class="mt-4" wire:click="clearFilters">{{ __('hata::resources.list.no_results.clear') }}</flux:button>
        @elseif (($emptyActions ?? null) !== null)
            <div class="mt-4">{{ $emptyActions }}</div>
        @endif
    </x-hata::admin.empty-state>
@else
    <div @class(['rounded-xl border border-zinc-200 bg-white px-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900/40' => $framed, 'border-t border-zinc-200 px-5 dark:border-white/10' => ! $framed])>
        <flux:table :paginate="$records->hasPages() || $framed ? $records : null" pagination:class="pb-3">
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
                    <flux:table.row :key="$record->getKey()" :class="isset($recordClasses) ? \Illuminate\Support\Arr::toCssClasses(\Illuminate\Support\Arr::wrap($recordClasses($record))) : null" data-test="list-row-{{ $record->getKey() }}">
                        @if ($selectable)
                            <flux:table.cell class="w-8">
                                <input type="checkbox" class="{{ $checkbox }}" value="{{ $record->getKey() }}" x-model="$wire.selected" data-row-check aria-label="{{ __('hata::common.bulk.select', ['title' => isset($rowLabel) ? $rowLabel($record) : '#'.$record->getKey()]) }}" data-test="select-record-{{ $record->getKey() }}" />
                            </flux:table.cell>
                        @endif
                        @foreach ($columns as $column)
                            @include('hata::partials.admin.lists.column-cell', ['column' => $column, 'record' => $record, 'context' => $context, 'cellFirst' => $loop->first, 'cellUrl' => $loop->first && $rowUrl !== null ? $rowUrl($record) : null, 'cellPlaceholder' => '—', 'cellBelow' => $loop->first ? ($rowBelow ?? null) : null, 'cellDepth' => $loop->first ? (($depths ?? null)[$record->getKey()] ?? null) : null, 'cellFlow' => $cellFlow, 'cellGiven' => $loop->first && isset($firstValues[$loop->parent->index]), 'cellGivenValue' => $loop->first ? ($firstValues[$loop->parent->index][0] ?? null) : null])
                        @endforeach
                        @if ($hasRowActions)
                            <flux:table.cell align="end">
                                <div class="flex items-center justify-end gap-1">
                                    @if ($inlineRowActions !== [])
                                        @include('hata::partials.admin.lists.inline-actions', ['record' => $record, 'context' => $context, 'actions' => $inlineRowActions])
                                    @endif
                                    @if ($hasMenuRowActions)
                                        <x-hata::admin.row-actions data-test="record-actions-{{ $record->getKey() }}">
                                            @include('hata::partials.admin.lists.row-actions', ['record' => $record, 'context' => $context, 'hasOwn' => false, 'inlineDrawn' => true])
                                        </x-hata::admin.row-actions>
                                    @endif
                                </div>
                            </flux:table.cell>
                        @endif
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
@endif
