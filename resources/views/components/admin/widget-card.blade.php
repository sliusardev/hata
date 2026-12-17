{{--
    The card of a widget (Hata\Widgets\Widget): its heading with the icon and the line under it, then the widget's
    content, the loading shape (`loading`: the lazy placeholder) or the error card (`failed`); `controls` (a chart's
    filter) end the heading row. `poll` (`10s`) makes the card the widget's polling root (`wire:poll.10s`); the
    placeholder never polls.
--}}
@props([
    'heading' => null,
    'description' => null,
    'icon' => null,
    'loading' => false,
    'failed' => false,
    'content' => null,
    'controls' => null,
    'poll' => null,
])

<div class="h-full" @if ($poll !== null) wire:poll.{{ $poll }} @endif>
    <flux:card class="flex h-full min-h-40 flex-col gap-5 p-5!">
        @if (filled($heading) || filled($description) || $icon || $controls)
            <div class="flex items-center gap-3">
                @if ($icon)
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-accent-content dark:bg-accent/15">
                        <flux:icon :icon="$icon" variant="outline" class="size-5" />
                    </div>
                @endif
                @if (filled($heading) || filled($description))
                    <div class="min-w-0" data-test="widget-title">
                        @if (filled($heading))
                            <flux:heading level="2" size="lg" class="truncate">{{ $heading }}</flux:heading>
                        @endif
                        @if (filled($description))
                            <flux:text class="mt-0.5 truncate text-sm">{{ $description }}</flux:text>
                        @endif
                    </div>
                @endif
                @if ($controls)
                    <div class="ms-auto shrink-0">{!! $controls !!}</div>
                @endif
            </div>
        @endif

        @if ($loading)
            <div class="flex flex-1 flex-col gap-3" aria-busy="true">
                <div class="h-4 w-2/3 animate-pulse rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                <div class="h-4 w-1/2 animate-pulse rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
                <div class="h-4 w-3/4 animate-pulse rounded bg-zinc-100 dark:bg-zinc-700/60"></div>
            </div>
        @elseif ($failed)
            <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('hata::dashboard.widget_failed')" />
        @else
            <div class="flex-1">{!! $content !!}</div>
        @endif
    </flux:card>
</div>
