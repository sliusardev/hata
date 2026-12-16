{{--
    The Positions tab of the Blocks cluster (Hata\Content\Pages\BlockPositionsPage).
--}}
@php
    $overview = $this->overview;
    $languages = $this->languages;
    $activeCodes = $this->activeCodes;
    $cardClasses = 'overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-white/10 dark:bg-zinc-900';
    $headerClasses = 'flex items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50/60 px-5 py-3.5 dark:border-white/10 dark:bg-white/[0.02]';
@endphp

<x-hata::admin.content :width="$this->contentWidth($this->naturalContentWidth())" class="space-y-8">
    <x-hata::admin.page-header :heading="$this->title()" :description="__('hata::blocks.positions.description')" />

    @if (! $this->hasPositions)
        <flux:callout icon="information-circle" variant="secondary" data-test="positions-no-theme">
            <flux:callout.heading>{{ __('hata::blocks.positions.no_theme.heading') }}</flux:callout.heading>
            <flux:callout.text>{{ __('hata::blocks.positions.no_theme.text') }}</flux:callout.text>
            @if ($this->managesThemes && ($themes = Hata\Hata::pages()->find('themes')) !== null)
                <x-slot name="actions">
                    <flux:button size="sm" :href="$themes->url()" wire:navigate icon="swatch">{{ __('hata::blocks.positions.no_theme.link') }}</flux:button>
                </x-slot>
            @endif
        </flux:callout>
    @else
        <div class="space-y-5" data-test="positions">
            @foreach ($overview['positions'] as $position)
                <div class="{{ $cardClasses }}" wire:key="position-{{ $position['key'] }}" data-test="position-{{ $position['key'] }}">
                    <div class="{{ $headerClasses }}">
                        <div class="flex min-w-0 flex-wrap items-baseline gap-x-2.5 gap-y-0.5">
                            <flux:heading level="2" class="break-words">{{ $position['label'] }}</flux:heading>
                            <span class="font-mono text-xs text-zinc-400 dark:text-zinc-500" title="{{ __('hata::blocks.positions.key', ['key' => $position['key']]) }}">{{ $position['key'] }}</span>
                        </div>
                        @if ($position['rows'] !== [])
                            <flux:badge size="sm" class="shrink-0">{{ trans_choice('hata::blocks.positions.count', count($position['rows'])) }}</flux:badge>
                        @endif
                    </div>

                    @if ($position['rows'] === [])
                        <div class="flex items-center gap-3 px-5 py-5" data-test="position-empty-{{ $position['key'] }}">
                            <flux:icon.inbox variant="outline" class="size-5 shrink-0 text-zinc-300 dark:text-zinc-600" />
                            <div>
                                <flux:text size="sm">{{ __('hata::blocks.positions.empty') }}</flux:text>
                                <flux:text size="sm" variant="subtle">{{ __('hata::blocks.positions.empty_hint') }}</flux:text>
                            </div>
                        </div>
                    @else
                        {{-- a drag by a block's handle ends in moveTo(position, group, place), as its buttons end in moveUp/moveDown; a
                             single block has neither, and the card is keyed by it so a second block makes it anew --}}
                        @php($draggable = $position['reorderable'] && count($position['rows']) > 1)
                        <div wire:key="position-list-{{ $position['key'] }}-{{ $draggable ? 'sortable' : 'still' }}" @if ($draggable) x-data="sortableRows({ action: 'moveTo', args: [@js($position['key'])], byId: true })" @endif>
                            @if ($draggable)
                                @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => false, 'tag' => 'li'])
                            @endif
                            <ul class="divide-y divide-zinc-100 dark:divide-white/5" @if ($draggable) x-ref="list" @endif data-test="position-rows-{{ $position['key'] }}">
                                @foreach ($position['rows'] as $row)
                                    @include('hata::partials.admin.blocks.position-row', [
                                        'row' => $row,
                                        'position' => $position['key'],
                                        'reorderable' => $draggable,
                                        'first' => $loop->first,
                                        'last' => $loop->last,
                                    ])
                                @endforeach
                            </ul>
                        </div>

                        @if (! $position['reorderable'])
                            <div class="flex items-center gap-2 border-t border-zinc-100 px-5 py-2.5 text-xs text-zinc-500 dark:border-white/5 dark:text-zinc-400" data-test="position-readonly-{{ $position['key'] }}">
                                <flux:icon.lock-closed variant="micro" class="shrink-0" />
                                {{ __('hata::blocks.positions.readonly') }}
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($overview['missing'] !== [])
        <div class="space-y-4" data-test="positions-missing">
            <div>
                <flux:heading size="lg" level="2">{{ __('hata::blocks.positions.missing.heading') }}</flux:heading>
                <flux:text size="sm" class="mt-1">{{ __('hata::blocks.positions.missing.description') }}</flux:text>
            </div>

            @foreach ($overview['missing'] as $missing)
                <div class="{{ $cardClasses }} border-dashed" wire:key="missing-position-{{ $missing['key'] }}" data-test="missing-position-{{ $missing['key'] }}">
                    <div class="{{ $headerClasses }}">
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:icon.exclamation-triangle variant="micro" class="shrink-0 text-amber-500" />
                            <span class="truncate font-mono text-sm font-medium text-zinc-700 dark:text-zinc-200" title="{{ __('hata::blocks.positions.key', ['key' => $missing['key']]) }}">{{ $missing['key'] }}</span>
                        </div>
                        <flux:badge size="sm" class="shrink-0">{{ trans_choice('hata::blocks.positions.count', count($missing['rows'])) }}</flux:badge>
                    </div>

                    <ul class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($missing['rows'] as $row)
                            @include('hata::partials.admin.blocks.position-row', [
                                'row' => $row,
                                'position' => $missing['key'],
                                'reorderable' => false,
                                'first' => $loop->first,
                                'last' => $loop->last,
                            ])
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex items-start gap-2 text-sm text-zinc-500 dark:text-zinc-400" data-test="positions-unplaced-hint">
        <flux:icon.information-circle variant="micro" class="mt-0.5 shrink-0" />
        <p>
            {{ __('hata::blocks.positions.unplaced_hint') }}
            <a href="{{ $this->unplacedUrl() }}" wire:navigate class="font-medium text-zinc-700 underline decoration-zinc-300 underline-offset-2 hover:decoration-zinc-500 dark:text-zinc-200 dark:decoration-zinc-600" data-test="positions-unplaced-link">{{ __('hata::blocks.positions.unplaced_link') }}</a>
        </p>
    </div>

    {{-- The last move saved at once: a bar offers to undo it for a while, held while hovered or focused, and Ctrl or
         Cmd+Z undoes too (`positionsUndo`, `undoMove()`, refused once the position changed). --}}
    @if ($this->lastMove !== null)
        <div
            wire:key="positions-undo-{{ $this->lastMove['group'] }}-{{ implode('.', $this->lastMove['order']) }}"
            x-data="positionsUndo({ position: @js($this->lastMove['position']), group: {{ $this->lastMove['group'] }}, from: {{ $this->lastMove['from'] }} })"
            x-on:keydown.window="shortcut($event)"
            x-on:mouseenter="hold(true)"
            x-on:mouseleave="hold(false)"
            x-on:focusin="hold(true)"
            x-on:focusout="hold(false)"
            x-show="shown"
            x-transition.opacity
            class="fixed inset-x-0 bottom-4 z-40 mx-auto flex w-fit max-w-[calc(100%-2rem)] items-center gap-3 rounded-xl border border-zinc-200 bg-white py-2 ps-4 pe-2 shadow-lg dark:border-zinc-700 dark:bg-zinc-800"
            role="status"
            data-test="positions-undo"
        >
            <flux:icon.check-circle variant="mini" class="shrink-0 text-green-600 dark:text-green-400" />
            <span class="text-sm text-zinc-700 dark:text-zinc-200">{{ __('hata::blocks.positions.moved') }}</span>
            <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" x-on:click="undo()" data-test="positions-undo-button">{{ __('hata::blocks.positions.undo') }}</flux:button>
            <flux:button size="sm" variant="ghost" icon="x-mark" x-on:click="shown = false" :aria-label="__('hata::common.actions.close')" />
        </div>
    @endif
</x-hata::admin.content>
