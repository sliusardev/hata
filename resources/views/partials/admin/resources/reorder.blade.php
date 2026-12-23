{{--
    The order of a resource's records, in place of its list (`ResourceListPage::$reordering`): every record of one
    language in a flat list to be dragged by its handle (the shared drag, `sortableRows`), moved by the keyboard or by
    the up and down buttons; each move is `reorderTo(id, place)`. Receives $resource and $records (one more than
    `ReorderRecords::LIMIT` when there are too many: then none is drawn).
--}}
@php
    $languages = $resource->isTranslatable() ? app(Hata\Support\Localization\ContentLocales::class)->all() : [];
    $limit = Hata\Actions\Resources\ReorderRecords::LIMIT;
    $tooMany = $records->count() > $limit;
@endphp

<div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-white/10 dark:bg-zinc-900" data-test="reorder">
    <div class="flex flex-col gap-3 border-b border-zinc-200 bg-zinc-50/60 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/[0.02]">
        <div class="min-w-0">
            <flux:heading level="2">{{ __('hata::resources.reorder.title') }}</flux:heading>
            <flux:text size="sm">{{ __(count($languages) > 1 ? 'hata::resources.reorder.hint_languages' : 'hata::resources.reorder.hint') }}</flux:text>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            @if (count($languages) > 1)
                <flux:select wire:model.live="reorderLocale" :aria-label="__('hata::resources.list.language')" class="min-w-36" data-test="reorder-language">
                    @foreach ($languages as $language)
                        <flux:select.option :value="$language->code">{{ $language->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:button variant="primary" wire:click="stopReordering" data-test="reorder-done">{{ __('hata::resources.reorder.done') }}</flux:button>
        </div>
    </div>

    @if ($tooMany || $records->isEmpty())
        <flux:text class="px-5 py-8 text-center" data-test="reorder-none">{{ $tooMany ? __('hata::resources.reorder.too_many', ['max' => $limit]) : __('hata::resources.reorder.few') }}</flux:text>
    @else
        <div wire:key="reorder-{{ $this->reorderLocale }}" x-data="sortableRows({ action: 'reorderTo', byId: true })">
            @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => false, 'tag' => 'li'])
            <ol class="divide-y divide-zinc-100 dark:divide-white/5" x-ref="list" data-test="reorder-list">
                @foreach ($records as $record)
                    @php($title = $resource->getRecordTitle($record))
                    <li class="flex items-center gap-3 px-5 py-2 data-[dragging]:hidden" wire:key="reorder-row-{{ $record->getKey() }}" data-sort-row data-id="{{ $record->getKey() }}" data-test="reorder-row-{{ $record->getKey() }}">
                        <div class="-ms-3 shrink-0">
                            @include('hata::partials.admin.sortable.handle', ['test' => 'reorder-handle-'.$record->getKey(), 'handleLabel' => __('hata::blocks.positions.drag', ['title' => $title])])
                        </div>
                        <span class="w-7 shrink-0 text-end text-xs tabular-nums text-zinc-400 dark:text-zinc-500">{{ $loop->iteration }}</span>
                        <span class="min-w-0 flex-1 truncate font-medium text-zinc-900 dark:text-white" data-sort-title>{{ $title }}</span>
                        <div class="flex shrink-0 items-center gap-0.5">
                            <flux:button size="sm" variant="ghost" icon="chevron-up" wire:click="reorderTo('{{ $record->getKey() }}', {{ $loop->index - 1 }})" :disabled="$loop->first" :aria-label="__('hata::blocks.positions.move_up', ['title' => $title])" data-test="reorder-up-{{ $record->getKey() }}" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" wire:click="reorderTo('{{ $record->getKey() }}', {{ $loop->index + 1 }})" :disabled="$loop->last" :aria-label="__('hata::blocks.positions.move_down', ['title' => $title])" data-test="reorder-down-{{ $record->getKey() }}" />
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    <x-hata::actions.modal />
</div>
