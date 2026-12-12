{{--
    The status of a theme's card on the Themes page (the `problem` ViewColumn of Hata\Livewire\Admin\ThemesPage): why the
    theme cannot be used (its manifest is broken, or putting it in use failed), else the kinds of page it leaves to the
    built-in views, else that it draws them all. Nothing on the built-in views' card.

    Variables: `record` (the card's Hata\Tables\Record), `context`.
--}}
@php
    $statusKey = $record->getKey();
    $statusProblem = $record->getAttribute('problem');
    $statusFallbacks = $record->getAttribute('fallbacks') ?? [];
@endphp
@if ($record->getAttribute('builtin') !== true)
    <div class="pt-3">
        @if ($statusProblem !== null)
            <flux:callout variant="danger" icon="x-circle" data-test="theme-broken-{{ $statusKey }}">
                <flux:callout.heading>{{ __($record->getAttribute('problem_kind') === 'broken' ? 'hata::themes.broken.heading' : 'hata::themes.failed.heading') }}</flux:callout.heading>
                <flux:callout.text><span class="font-mono text-xs break-words">{{ $statusProblem }}</span></flux:callout.text>
            </flux:callout>
        @elseif ($statusFallbacks === [])
            <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400" data-test="theme-covers-all-{{ $statusKey }}">
                <flux:icon name="check-circle" variant="mini" class="size-5 shrink-0 text-green-600 dark:text-green-400" />
                {{ __('hata::themes.fallbacks.none') }}
            </div>
        @else
            <div class="space-y-2">
                <flux:text size="sm" class="font-medium">{{ __('hata::themes.fallbacks.heading') }}</flux:text>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($statusFallbacks as $kind)
                        <flux:badge size="sm" data-test="theme-fallback-{{ $statusKey }}-{{ $kind }}">{{ __("hata::themes.kinds.{$kind}") }}</flux:badge>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endif
