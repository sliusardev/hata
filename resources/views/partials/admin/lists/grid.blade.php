{{--
    The records of a list as cards (`contentGrid()`), drawn by `partials/admin/lists/table` in place of the rows when
    there are records (the empty state stays `records`'). A card draws the columns in their order, each on its own
    line and without labels, or as `layout` arranges them (`Stack`, `Split`), a column a module added after them; an
    image 100% wide that comes first spans the card's top. The first column with text is the title: linked by
    `rowUrl`, with `rowBelow` under it. The checkbox (when `selectable`) sits in the top-left corner and the "⋮" menu
    (when the list has menu actions) in the top-right; the inline actions in a right-aligned footer. Pagination below.

    Variables: as `records`, plus `grid` (the ContentGrid) and `layout` (a Stack or null).
--}}
@php
    $inlineRowActions = $hasRowActions ? array_values(array_filter($this->listRowActions, fn ($action): bool => $action->isInline())) : [];
    $hasMenuRowActions = $hasRowActions && count($inlineRowActions) < count($this->listRowActions);
    $cardColumns = [];

    foreach ($columns as $column) {
        $cardColumns[$column->key] = $column;
    }

    $cardNodes = $layout?->components ?? $columns;
    $laidOut = $layout !== null ? array_map(fn ($column): string => $column->name, $layout->columns()) : [];
    $cardExtra = $layout !== null ? array_values(array_filter($columns, fn ($column): bool => ! in_array($column->key, $laidOut, true))) : [];
    $firstNode = $cardNodes[0] ?? null;
    $firstKey = $firstNode instanceof \Hata\Support\Admin\Lists\TableColumn ? $firstNode->key : ($firstNode instanceof \Hata\Tables\Columns\Column ? $firstNode->name : null);
    $cover = $firstKey !== null && ($cardColumns[$firstKey] ?? null)?->cover === true ? $cardColumns[$firstKey] : null;
    $bodyNodes = $cover !== null ? array_slice($cardNodes, 1) : $cardNodes;
@endphp

<div class="space-y-4">
    @if ($selectable)
        <label class="flex w-fit items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
            <input type="checkbox" class="{{ $checkbox }}" x-bind:checked="allPicked()" x-effect="$el.indeterminate = somePicked()" x-on:change="pickAll($event.target.checked)" data-test="select-all" />
            {{ __('hata::resources.list.select_all') }}
        </label>
    @endif

    <div class="{{ $grid->classes() }}" @if ($grid->style() !== null) style="{{ $grid->style() }}" @endif data-test="list-grid">
        @foreach ($records as $record)
            @php
                $cardKey = $record->getKey();
                $cardValues = [];

                foreach ($cardColumns as $key => $column) {
                    $cardValues[$key] = $column->value instanceof \Closure ? ($column->value)($record, $context) : null;
                }

                $titleKey = null;

                foreach ([...array_map(fn ($column): string => $column->name, $layout?->columns() ?? []), ...array_keys($cardColumns)] as $key) {
                    if (isset($cardColumns[$key]) && is_string($cardValues[$key]) && $cardValues[$key] !== '') {
                        $titleKey = $key;
                        break;
                    }
                }

                $card = [
                    'record' => $record,
                    'context' => $context,
                    'cardColumns' => $cardColumns,
                    'cardValues' => $cardValues,
                    'titleKey' => $titleKey,
                    'titleUrl' => $titleKey !== null && $rowUrl !== null ? $rowUrl($record) : null,
                    'titleBelow' => $rowBelow ?? null,
                ];
                $cardCheck = $selectable ? __('hata::common.bulk.select', ['title' => isset($rowLabel) ? $rowLabel($record) : '#'.$cardKey]) : null;
            @endphp
            <div
                wire:key="card-{{ $cardKey }}"
                @class([
                    'relative flex min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900',
                    isset($recordClasses) ? \Illuminate\Support\Arr::toCssClasses(\Illuminate\Support\Arr::wrap($recordClasses($record))) : '',
                ])
                data-test="card-{{ $cardKey }}"
            >
                @if ($cover !== null)
                    <div class="relative">
                        @include('hata::partials.admin.lists.card-column', [...$card, 'column' => $cover, 'bare' => true])

                        @if ($selectable)
                            <span class="absolute start-3 top-3 flex rounded-md bg-white/90 p-1.5 shadow-xs dark:bg-zinc-900/90">
                                <input type="checkbox" class="{{ $checkbox }}" value="{{ $cardKey }}" x-model="$wire.selected" data-row-check aria-label="{{ $cardCheck }}" data-test="select-record-{{ $cardKey }}" />
                            </span>
                        @endif
                        @if ($hasMenuRowActions)
                            <span class="absolute end-3 top-3 rounded-lg bg-white/90 shadow-xs dark:bg-zinc-900/90">
                                <x-hata::admin.row-actions data-test="record-actions-{{ $cardKey }}">
                                    @include('hata::partials.admin.lists.row-actions', ['record' => $record, 'context' => $context, 'hasOwn' => false, 'inlineDrawn' => true])
                                </x-hata::admin.row-actions>
                            </span>
                        @endif
                    </div>
                @endif

                <div class="flex flex-1 flex-col gap-4 p-5">
                    <div class="flex items-start gap-3">
                        @if ($cover === null && $selectable)
                            <input type="checkbox" class="{{ $checkbox }} mt-0.5" value="{{ $cardKey }}" x-model="$wire.selected" data-row-check aria-label="{{ $cardCheck }}" data-test="select-record-{{ $cardKey }}" />
                        @endif

                        <div class="flex min-w-0 flex-1 flex-col gap-1 text-sm text-zinc-600 dark:text-zinc-300">
                            @foreach ($bodyNodes as $node)
                                @include('hata::partials.admin.lists.card-layout', [...$card, 'node' => $node, 'inSplit' => false])
                            @endforeach
                            @foreach ($cardExtra as $column)
                                @include('hata::partials.admin.lists.card-column', [...$card, 'column' => $column])
                            @endforeach
                        </div>

                        @if ($cover === null && $hasMenuRowActions)
                            <div class="-me-2 -mt-1.5 shrink-0">
                                <x-hata::admin.row-actions data-test="record-actions-{{ $cardKey }}">
                                    @include('hata::partials.admin.lists.row-actions', ['record' => $record, 'context' => $context, 'hasOwn' => false, 'inlineDrawn' => true])
                                </x-hata::admin.row-actions>
                            </div>
                        @endif
                    </div>

                    @if ($inlineRowActions !== [])
                        <div class="mt-auto flex flex-wrap items-center justify-end gap-2" data-test="record-footer-{{ $cardKey }}">
                            @include('hata::partials.admin.lists.inline-actions', ['record' => $record, 'context' => $context, 'actions' => $inlineRowActions])
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($records->hasPages())
        <flux:pagination :paginator="$records" />
    @endif
</div>
