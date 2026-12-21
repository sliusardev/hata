{{--
    The table of a list of records, in a card: the header from the columns (sortable ones call the page's `sortBy`),
    a row per record with the first column linked, the record actions (inline, then the "⋮" menu), the checkbox
    column, select-all and the bulk bar of the bulk actions (when `$selectable`), the toolbar actions beside the search
    and filters, the actions' modal (`<x-hata::actions.modal />`, drawn once per render), pagination, and the empty
    state when there is no record. Needs the HasListExtensions trait.

    Variables: `columns` (list of TableColumn), `records` (a paginator), `context` (the ListContext), `sortBy` and
    `direction` (the active sort), `selectable` (bool), `rowUrl` (Closure(Model): ?string, the first column's link),
    `emptyHeading`, `emptyText`; optional `searchable` (a search field bound to the page's `search`), `rowLabel`
    (Closure(Model): string, names a row's checkbox), `emptyIcon` and `filtered` (the empty state offers to clear the
    search and filters), `rowBelow` (a view under the first column's value: a translatable resource's chips),
    `recordClasses` (Closure(Model): string|array|null, a row's or a card's own
    classes), `grid` (a ContentGrid: the records as cards, `partials/admin/lists/grid`, with a select of the sortable
    columns and a direction toggle in the toolbar, both calling `sortBy`), `layout` (the cards' Stack/Split), `depths`
    (a tree's depth per record key: the first column indented) and `treeOrder` ("Tree order" in the toolbar, calling
    the page's `resetSort`), `toolbarActions` (an Htmlable at the right end of the toolbar row: a relation manager's
    header actions; the row is drawn for them alone too). A Hata page and a resource's list draw it as `{{ $this->table }}` (`Hata\Tables\TableView`,
    which passes these); the users' and the content lists include it with them. The registered filters stand beside the search field. The card itself (header, rows,
    pagination, empty state) is `partials/admin/lists/records`, which `<x-hata::admin.table>` draws too.
--}}
@php
    $checkbox = 'hata-checkbox';
    $hasRecordActions = $this->listHasActions('record');
    $listToolbar = $this->visibleActionsIn('toolbar', $this->listActionContext('toolbar'));
    $grid ??= null;
    $gridSortable = $grid !== null ? array_values(array_filter($columns, fn ($column): bool => $column->sort !== null)) : [];
    $gridSorted = collect($gridSortable)->contains(fn ($column): bool => $column->key === $sortBy);
@endphp

<div @if ($selectable) x-data="{
        pageIds() { return [...$el.querySelectorAll('[data-row-check]')].map((box) => box.value) },
        allPicked() { const ids = this.pageIds(); return ids.length > 0 && ids.every((id) => $wire.selected.includes(id)) },
        somePicked() { const ids = this.pageIds(); return ids.some((id) => $wire.selected.includes(id)) && ! this.allPicked() },
        pickAll(on) { $wire.selected = on ? this.pageIds() : [] },
    }" @endif class="space-y-4" data-test="list-table">
    @php($toolbarActions ??= null)
    @if (($searchable ?? false) || $this->listFilters !== [] || $listToolbar !== [] || $gridSortable !== [] || ($treeOrder ?? false) || $toolbarActions !== null)
        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            @if ($searchable ?? false)
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    icon="magnifying-glass"
                    :placeholder="__('hata::resources.list.search')"
                    :aria-label="__('hata::resources.list.search')"
                    maxlength="200"
                    clearable
                    class="sm:max-w-xs sm:flex-1 sm:basis-48"
                    data-test="list-search"
                />
            @endif

            @include('hata::partials.admin.lists.filters')

            @if ($gridSortable !== [])
                <div class="flex items-center gap-2 sm:ms-auto" data-test="grid-sort-controls">
                    <flux:select wire:change="sortBy($event.target.value)" :aria-label="__('hata::resources.list.sort.label')" class="w-full sm:w-52" data-test="grid-sort">
                        @unless ($gridSorted)
                            <flux:select.option value="" selected disabled>{{ __('hata::resources.list.sort.default') }}</flux:select.option>
                        @endunless
                        @foreach ($gridSortable as $column)
                            <flux:select.option :value="$column->key" :selected="$column->key === $sortBy">{{ \Hata\Support\Translation\VendorTranslations::label($column->label) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($gridSorted)
                        @php($directionLabel = __($direction === 'desc' ? 'hata::resources.list.sort.descending' : 'hata::resources.list.sort.ascending'))
                        <flux:tooltip :content="$directionLabel">
                            <flux:button square :icon="$direction === 'desc' ? 'bars-arrow-down' : 'bars-arrow-up'" wire:click="sortBy({{ \Illuminate\Support\Js::from($sortBy) }})" :aria-label="$directionLabel" data-test="grid-sort-direction" />
                        </flux:tooltip>
                    @endif
                </div>
            @endif

            @if ($treeOrder ?? false)
                <flux:button variant="ghost" icon="bars-3-bottom-left" wire:click="resetSort" @class(['sm:ms-auto' => $gridSortable === []]) data-test="tree-order">
                    {{ __('hata::resources.list.tree_order') }}
                </flux:button>
            @endif

            @if ($listToolbar !== [])
                <div @class(['flex flex-wrap items-center gap-2', 'sm:ms-auto' => $gridSortable === [] && ! ($treeOrder ?? false)]) data-test="list-toolbar">
                    @foreach ($listToolbar as $toolbarItem)
                        @if ($toolbarItem instanceof \Hata\Actions\ActionGroup)
                            <x-hata::actions.group :group="$toolbarItem" :context="$this->listActionContext('toolbar')" size="base" wire:key="toolbar-group-{{ $loop->index }}" />
                        @else
                            <x-hata::actions.button :action="$toolbarItem" :context="$this->listActionContext('toolbar')" size="base" wire:key="toolbar-action-{{ $toolbarItem->getName() }}" data-test="toolbar-action-{{ $toolbarItem->getName() }}" />
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($toolbarActions !== null)
                <div @class(['flex flex-wrap items-center gap-2', 'sm:ms-auto' => $gridSortable === [] && ! ($treeOrder ?? false) && $listToolbar === []]) data-test="list-toolbar-actions">
                    {{ $toolbarActions }}
                </div>
            @endif
        </div>
    @endif

    @if ($grid !== null && $records->isNotEmpty())
        @include('hata::partials.admin.lists.grid', ['checkbox' => $checkbox, 'hasRecordActions' => $hasRecordActions])
    @else
        @include('hata::partials.admin.lists.records', ['checkbox' => $checkbox, 'hasRecordActions' => $hasRecordActions])
    @endif

    @if ($selectable && $records->isNotEmpty())
        <div x-cloak x-show="$wire.selected.length > 0" class="sticky bottom-4 z-10 flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-2.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-900" data-test="bulk-bar">
            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('hata::common.bulk.selected') }} <span class="tabular-nums" x-text="$wire.selected.length"></span></span>

            <div class="flex flex-wrap items-center gap-2 sm:ms-auto">
                @include('hata::partials.admin.lists.bulk-actions')
                <flux:button size="sm" variant="ghost" x-on:click="$wire.selected = []">{{ __('hata::common.bulk.clear') }}</flux:button>
            </div>
        </div>
    @endif

    <x-hata::actions.modal />
</div>
