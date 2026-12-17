{{--
    A form's card under a heading (a Section, the resource form's side cards, a FormCard with a heading), which may fold
    it (`collapsible`). Folding happens in the browser (Alpine, no request); the inputs stay in the page, so their values
    and the leave-page warning stay. With `storeKey` the open or folded state is kept in localStorage under that key
    (`hata.collapsed.<form target>.<card key>`): read back by the layout's inline script before the page is painted
    (partials/collapsed-cards-script, so a kept state never flashes) and by Alpine when it starts. A card holding a
    validation error (`errorKeys`) opens: a small keyed marker drawn only then sets it open when it appears, so the card
    keeps its wire:key and, once the error is fixed, stays as the user left it. The marker's key holds the component's
    `formErrorRound` (InteractsWithForm), so each failed save opens the card again, even with the same error.

    Props: `heading` (the text), `icon` (a Flux icon name, micro, before it), `description` (a line under the heading,
    shown folded too), `collapsible` (false draws the same heading, unfolding), `collapsed` (starts folded), `storeKey`
    (persists the state), `errorKeys` (the card's error keys; any opens it), `spacing` (the space between the heading and
    the content: 5 by default, 4 or 3). Slots: the content, and `aside` (a summary: muted, after the title with " · "
    between them, shown folded too). The attributes go to the card's frame.

    Folding, the heading (an h2) holds the button (the accordion pattern): the whole heading row, its text aligned with
    the card's content, a hover background and a focus ring, a chevron in a small square at its right end that points
    down while folded and up while open (by `aria-expanded`); its tooltip and screen-reader text say "Collapse" or
    "Expand".
--}}
@props([
    'heading',
    'icon' => null,
    'description' => null,
    'collapsible' => false,
    'collapsed' => false,
    'storeKey' => null,
    'errorKeys' => [],
    'spacing' => 5,
])
@php
    $errored = $collapsible && $errorKeys !== [];
    $startsOpen = ! $collapsible || ! $collapsed || $errored;
    [$headGap, $bodyGap] = match ((int) $spacing) {
        3 => ['mb-3', 'pt-3'],
        4 => ['mb-4', 'pt-4'],
        default => ['mb-5', 'pt-5'],
    };
    $livewireComponent = app('livewire')->current();
    $livewireId = $livewireComponent instanceof Livewire\Component ? $livewireComponent->getId() : '';
    $errorRound = $livewireComponent instanceof Livewire\Component && property_exists($livewireComponent, 'formErrorRound') ? $livewireComponent->formErrorRound : 0;
    $bodyId = 'card-'.substr(md5($livewireId.'|'.($storeKey ?? '').'|'.$attributes->get('wire:key', '').'|'.$attributes->get('data-test', '').'|'.$heading), 0, 12);
    $collapseLabel = __('hata::common.actions.collapse');
    $expandLabel = __('hata::common.actions.expand');
@endphp
@if (! $collapsible)
    <div {{ $attributes }}>
        <div class="{{ $headGap }}">
            <flux:heading level="2" class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                @if ($icon !== null)
                    <flux:icon :name="$icon" variant="micro" class="shrink-0 text-zinc-400" />
                @endif
                <span class="min-w-0 break-words">{{ $heading }}</span>
                @isset($aside)
                    <span class="flex min-w-0 items-center gap-2 font-normal text-zinc-500 dark:text-zinc-400">
                        <span aria-hidden="true">·</span>
                        {{ $aside }}
                    </span>
                @endisset
            </flux:heading>
            @if (filled($description))
                <flux:text class="mt-1" data-test="card-description">{{ $description }}</flux:text>
            @endif
        </div>
        {{ $slot }}
    </div>
@else
    <div
        {{ $attributes }}
        x-data="{
            open: @js($startsOpen),
            init() {
                if (@js($storeKey) === null || @js($errored)) { return }
                try { const kept = localStorage.getItem(@js($storeKey)); if (kept !== null) { this.open = kept === '1' } } catch (error) {}
            },
            toggle() {
                this.open = ! this.open;
                if (@js($storeKey) === null) { return }
                try { localStorage.setItem(@js($storeKey), this.open ? '1' : '0') } catch (error) {}
            },
        }"
        data-collapsible
        data-collapsed="{{ $startsOpen ? 'false' : 'true' }}"
        data-collapse-body="{{ $bodyId }}"
        @if ($storeKey !== null) data-collapse-key="{{ $storeKey }}" @endif
        @if ($errored) data-errored @endif
    >
        @if ($errored)
            {{-- appears with a new error set: opens the card once, then leaves it to the user --}}
            <span hidden wire:key="{{ $bodyId }}-errors-{{ $errorRound }}-{{ md5(implode('|', $errorKeys)) }}" x-init="open = true"></span>
        @endif
        <flux:heading level="2">
            <button
                type="button"
                x-on:click="toggle()"
                aria-expanded="{{ $startsOpen ? 'true' : 'false' }}"
                x-bind:aria-expanded="open ? 'true' : 'false'"
                aria-controls="{{ $bodyId }}"
                title="{{ $startsOpen ? $collapseLabel : $expandLabel }}"
                x-bind:title="open ? @js($collapseLabel) : @js($expandLabel)"
                class="group -mx-2 -my-1.5 flex w-[calc(100%+1rem)] cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-start transition-colors hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:hover:bg-white/5"
                data-test="card-toggle"
            >
                <span class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                    @if ($icon !== null)
                        <flux:icon :name="$icon" variant="micro" class="shrink-0 text-zinc-400" />
                    @endif
                    <span class="min-w-0 break-words">{{ $heading }}</span>
                    @isset($aside)
                        <span class="flex min-w-0 items-center gap-2 font-normal text-zinc-500 dark:text-zinc-400">
                            <span aria-hidden="true">·</span>
                            {{ $aside }}
                        </span>
                    @endisset
                    <span class="sr-only" x-text="open ? @js($collapseLabel) : @js($expandLabel)">{{ $startsOpen ? $collapseLabel : $expandLabel }}</span>
                </span>
                <span class="flex size-8 shrink-0 items-center justify-center rounded-md text-zinc-500 transition-colors group-hover:bg-zinc-800/5 group-hover:text-zinc-800 dark:text-zinc-400 dark:group-hover:bg-white/10 dark:group-hover:text-white" aria-hidden="true" data-test="card-chevron">
                    <flux:icon.chevron-down variant="mini" class="transition-transform duration-200 group-aria-expanded:rotate-180" />
                </span>
            </button>
        </flux:heading>
        @if (filled($description))
            <flux:text class="mt-1" data-test="card-description">{{ $description }}</flux:text>
        @endif
        <div id="{{ $bodyId }}" x-show="open" x-collapse @unless ($startsOpen) style="display: none" @endunless data-test="card-body">
            <div class="{{ $bodyGap }}">
                {{ $slot }}
            </div>
        </div>
    </div>
@endif
