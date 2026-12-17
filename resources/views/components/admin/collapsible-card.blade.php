{{--
    A form's card with a heading that may fold it (Section::collapsible(), the resource form's side cards, a FormCard
    with a heading). Folding happens in the browser (Alpine, no request); the inputs stay in the page, so their values
    and the leave-page warning stay. With `storeKey` the open or folded state is kept in localStorage under that key
    (`hata.collapsed.<form target>.<card key>`) and read back when the card is drawn; a card holding a validation error
    (`errored`) is drawn open whatever was kept.

    Props: `heading` (the text), `icon` (a Flux icon name, micro, before it), `description` (a line under it, shown
    folded too), `collapsible` (false draws a plain heading), `collapsed` (starts folded), `storeKey` (persists the
    state), `errored` (forces it open), `headingClass` (the heading row's space under it when open, `mb-5` by default).
    Slots: the content, and `aside` (a summary: muted, after the title, " · " between them, shown folded too). The
    attributes go to the card's frame.

    Folding, the whole heading row is the button (a hover background, a focus ring, its text aligned with the card's
    content), with a chevron in a small square at its right end: down while folded, turned up while open; its label
    and tooltip say "Collapse" or "Expand".
--}}
@props([
    'heading',
    'icon' => null,
    'description' => null,
    'collapsible' => false,
    'collapsed' => false,
    'storeKey' => null,
    'errored' => false,
    'headingClass' => 'mb-5',
])
@php
    $startsOpen = ! $collapsible || ! $collapsed || $errored;
    $bodyId = 'card-'.substr(md5(($storeKey ?? '').'|'.$attributes->get('wire:key', '').'|'.$attributes->get('data-test', '').'|'.$heading), 0, 12);
@endphp
@if (! $collapsible)
    <div {{ $attributes }}>
        <div class="{{ $headingClass }}">
            <div class="flex items-center justify-between gap-3">
                <flux:heading level="2" class="flex min-w-0 items-center gap-2">
                    @if ($icon !== null)
                        <flux:icon :name="$icon" variant="micro" class="shrink-0 text-zinc-400" />
                    @endif
                    <span class="min-w-0 break-words">{{ $heading }}</span>
                </flux:heading>
                {{ $aside ?? '' }}
            </div>
            @if (filled($description))
                <flux:text class="mt-1 text-xs" data-test="card-description">{{ $description }}</flux:text>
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
        @if ($storeKey !== null) data-collapse-key="{{ $storeKey }}" @endif
    >
        {{-- the whole heading row folds the card; the chevron at its end points down folded, up open --}}
        <button
            type="button"
            x-on:click="toggle()"
            aria-expanded="{{ $startsOpen ? 'true' : 'false' }}"
            x-bind:aria-expanded="open ? 'true' : 'false'"
            aria-controls="{{ $bodyId }}"
            aria-label="{{ $heading }}: {{ $startsOpen ? __('hata::common.actions.collapse') : __('hata::common.actions.expand') }}"
            x-bind:aria-label="@js($heading.': ') + (open ? @js(__('hata::common.actions.collapse')) : @js(__('hata::common.actions.expand')))"
            title="{{ $startsOpen ? __('hata::common.actions.collapse') : __('hata::common.actions.expand') }}"
            x-bind:title="open ? @js(__('hata::common.actions.collapse')) : @js(__('hata::common.actions.expand'))"
            class="group -mx-2 -my-1.5 flex w-[calc(100%+1rem)] cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-start transition-colors hover:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-500 dark:hover:bg-white/5"
            data-test="card-toggle"
        >
            <span class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                @if ($icon !== null)
                    <flux:icon :name="$icon" variant="micro" class="shrink-0 text-zinc-400" />
                @endif
                <flux:heading level="2" class="min-w-0 break-words">{{ $heading }}</flux:heading>
                @isset($aside)
                    <span class="flex min-w-0 items-center gap-2 text-zinc-500 dark:text-zinc-400">
                        <span aria-hidden="true">·</span>
                        {{ $aside }}
                    </span>
                @endisset
            </span>
            <span class="flex size-8 shrink-0 items-center justify-center rounded-md text-zinc-500 transition-colors group-hover:bg-zinc-800/5 group-hover:text-zinc-800 dark:text-zinc-400 dark:group-hover:bg-white/10 dark:group-hover:text-white" data-test="card-chevron">
                <flux:icon.chevron-down variant="mini" class="transition-transform duration-200" x-bind:class="open ? 'rotate-180' : ''" />
            </span>
        </button>
        @if (filled($description))
            <flux:text class="mt-1 text-xs" data-test="card-description">{{ $description }}</flux:text>
        @endif
        <div id="{{ $bodyId }}" x-show="open" x-collapse @unless ($startsOpen) style="display: none" @endunless data-test="card-body">
            <div class="{{ str_replace('mb-', 'pt-', $headingClass) }}">
                {{ $slot }}
            </div>
        </div>
    </div>
@endif
