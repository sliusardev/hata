{{--
    One block of the Positions page.

    Receives:
    - $row          a row of `Hata\Content\Pages\BlockPositionsPage::overview()` (group, type, typeLabel, typeActive, title, editUrl,
                    records, published, where, fallback);
    - $position     the key of the position the row is in;
    - $reorderable  whether the drag handle and the up and down buttons are drawn (the list's `sortableRows`);
    - $first, $last the row's place, to disable the button that would go past the end;
    - $languages, $activeCodes  the site's languages and the switched-on codes (from the page).
--}}
@php
    $group = $row['group'];
    $muted = ! $row['published'] || ! $row['typeActive'];
@endphp

<li
    class="flex items-center gap-4 px-5 py-3 data-[dragging]:hidden"
    wire:key="position-block-{{ $position }}-{{ $group }}"
    data-position-block="{{ $group }}"
    @if ($reorderable) data-sort-row data-id="{{ $group }}" @endif
    data-test="position-block-{{ $group }}"
>
    @if ($reorderable)
        <div class="-ms-3 -me-2 shrink-0">
            @include('hata::partials.admin.sortable.handle', ['test' => 'position-handle-'.$group, 'handleLabel' => __('hata::blocks.positions.drag', ['title' => $row['title']])])
        </div>
    @endif
    <div @class(['min-w-0 flex-1', 'opacity-60' => $muted])>
        <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
            @if ($row['editUrl'] !== null)
                <a href="{{ $row['editUrl'] }}" wire:navigate class="truncate font-medium text-zinc-900 hover:underline dark:text-white" data-sort-title data-test="position-block-link-{{ $group }}">{{ $row['title'] }}</a>
            @else
                <span class="truncate font-medium text-zinc-900 dark:text-white" data-sort-title>{{ $row['title'] }}</span>
            @endif
            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['typeLabel'] }}</span>
            @if (! $row['typeActive'])
                <flux:badge size="sm" color="red" icon="no-symbol" title="{{ __('hata::blocks.positions.type_off_hint') }}" data-test="block-type-off-{{ $group }}">{{ __('hata::blocks.positions.type_off') }}</flux:badge>
            @endif
            @if (! $row['published'])
                <flux:badge size="sm" color="amber" title="{{ __('hata::blocks.positions.draft_hint') }}" data-test="block-draft-{{ $group }}">{{ __('hata::blocks.positions.draft') }}</flux:badge>
            @endif
        </div>

        <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-zinc-500 dark:text-zinc-400">
            @if (count($languages) > 1)
                @if ($row['typeActive'])
                    @include('hata::partials.admin.translations.chips', [
                        'slots' => Hata\Support\Content\EntryTranslationSlots::for($row['type'], $languages, $row['records'], [], $activeCodes, null, null, false),
                    ])
                @else
                    {{-- a type that is off has no admin pages: the codes are not links --}}
                    <span class="flex flex-wrap items-center gap-1" data-test="translation-chips">
                        @foreach ($row['records'] as $record)
                            <span class="inline-flex h-5 min-w-7 items-center justify-center rounded bg-zinc-100 px-1 text-[11px] font-semibold uppercase leading-none text-zinc-500 dark:bg-white/10 dark:text-zinc-400" data-state="{{ $record->isPublic() ? 'published' : 'draft' }}">{{ $record->locale }}</span>
                        @endforeach
                    </span>
                @endif
            @endif

            <span class="inline-flex items-center gap-1">
                <flux:icon.eye variant="micro" class="shrink-0 text-zinc-400" />
                <span data-test="block-where-{{ $group }}">{{ $row['where'] }}</span>
            </span>

            @if ($row['fallback'])
                <span class="inline-flex items-center gap-1" title="{{ __('hata::blocks.positions.fallback_hint') }}" data-test="block-fallback-{{ $group }}">
                    <flux:icon.language variant="micro" class="shrink-0 text-zinc-400" />
                    {{ __('hata::blocks.positions.fallback') }}
                </span>
            @endif
        </div>
    </div>

    @if ($reorderable)
        <div class="flex shrink-0 items-center gap-0.5">
            <flux:button
                size="sm"
                variant="ghost"
                icon="chevron-up"
                wire:click="moveUp('{{ $position }}', {{ $group }})"
                :disabled="$first"
                :aria-label="__('hata::blocks.positions.move_up', ['title' => $row['title']])"
                data-test="move-up-{{ $group }}"
            />
            <flux:button
                size="sm"
                variant="ghost"
                icon="chevron-down"
                wire:click="moveDown('{{ $position }}', {{ $group }})"
                :disabled="$last"
                :aria-label="__('hata::blocks.positions.move_down', ['title' => $row['title']])"
                data-test="move-down-{{ $group }}"
            />
        </div>
    @endif
</li>
