<?php

use Hata\Livewire\Admin\ThemesPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ThemesPage {
    public function render(): mixed
    {
        return $this->view()->title(__('hata::themes.title'));
    }
}; ?>

@php
    $themes = $this->themes;
    $active = $this->active;
    $links = $this->assetLinks;
    $previewing = $this->previewing;
    $cardClasses = 'flex flex-col overflow-hidden rounded-xl border bg-white dark:bg-zinc-900';
    $iconClasses = 'flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-200';
    $confirmingName = null;

    if ($confirming !== null && $confirming !== '') {
        $confirmingName = collect($themes)->firstWhere('key', $confirming)['name'] ?? $confirming;
    }
@endphp

<x-hata::admin.content section="themes" natural="7xl" class="space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ __('hata::themes.title') }}</flux:heading>
            <flux:subheading>{{ __('hata::themes.description') }}</flux:subheading>
        </div>

        <x-hata::admin.content-width-toggle />
    </div>

    @if ($previewing !== null)
        <flux:callout icon="eye" variant="secondary" data-test="themes-previewing">
            <flux:callout.heading>{{ __('hata::themes.preview.callout_heading', ['name' => $previewing['name']]) }}</flux:callout.heading>
            <flux:callout.text>{{ __('hata::themes.preview.callout_text') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="app(Hata\Support\Localization\ContentLocales::class)->route('home')" icon="arrow-top-right-on-square">{{ __('hata::themes.preview.open_site') }}</flux:button>
                <form method="POST" action="{{ route('admin.themes.preview.stop') }}">
                    @csrf
                    @method('DELETE')
                    <flux:button size="sm" type="submit" data-test="themes-preview-stop">{{ __('hata::themes.preview.stop') }}</flux:button>
                </form>
            </x-slot>
        </flux:callout>
    @endif

    @if ($active['state'] === 'missing')
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="themes-active-missing">
            <flux:callout.heading>{{ __('hata::themes.active_missing.heading') }}</flux:callout.heading>
            <flux:callout.text>{{ __('hata::themes.active_missing.text', ['key' => $active['key']]) }}</flux:callout.text>
        </flux:callout>
    @elseif ($active['state'] === 'broken')
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="themes-active-unusable">
            <flux:callout.heading>{{ __('hata::themes.active_broken.heading') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('hata::themes.active_broken.text', ['name' => $active['name']]) }}
                <span class="mt-2 block font-mono text-xs break-words">{{ $active['reason'] }}</span>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,22rem),22rem))] gap-5" data-test="themes-grid">
        {{-- The built-in views: no theme --}}
        @php $builtinActive = $active['key'] === null; @endphp
        <div
            class="{{ $cardClasses }} {{ $builtinActive ? 'border-accent ring-1 ring-accent' : 'border-zinc-200 dark:border-white/10' }}"
            wire:key="theme-card-builtin"
            data-test="theme-card-builtin"
        >
            <div class="flex aspect-[3/2] items-center justify-center bg-zinc-100 dark:bg-white/5">
                <x-hata::app-logo-icon class="size-16 text-zinc-400 dark:text-zinc-500" />
            </div>

            <div class="flex flex-1 flex-col gap-4 p-5">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading level="2">{{ __('hata::themes.builtin.name') }}</flux:heading>
                        @if ($builtinActive)
                            <flux:badge size="sm" color="green" icon="check" data-test="theme-active-builtin">{{ __('hata::themes.active') }}</flux:badge>
                        @endif
                    </div>
                    <flux:text size="sm">{{ __('hata::themes.builtin.description') }}</flux:text>
                </div>

                @if (! $builtinActive)
                    <div class="mt-auto flex justify-end gap-2">
                        <flux:button size="sm" variant="primary" wire:click="confirmActivate('')" data-test="theme-activate-builtin">
                            {{ __('hata::themes.actions.activate') }}
                        </flux:button>
                    </div>
                @endif
            </div>
        </div>

        @foreach ($themes as $theme)
            @php
                $isActive = $active['key'] === $theme['key'];
                $problem = $theme['broken'] ?? $theme['failed'];
                $activatable = $theme['broken'] === null && (! $isActive || $theme['failed'] !== null);
            @endphp
            <div
                class="{{ $cardClasses }} {{ $isActive && $problem === null ? 'border-accent ring-1 ring-accent' : 'border-zinc-200 dark:border-white/10' }}"
                wire:key="theme-card-{{ $theme['key'] }}"
                data-test="theme-card-{{ $theme['key'] }}"
            >
                @if ($theme['screenshot'] !== null)
                    <img
                        src="{{ $theme['screenshot'] }}"
                        alt=""
                        loading="lazy"
                        decoding="async"
                        class="aspect-[3/2] w-full bg-zinc-100 object-cover dark:bg-white/5"
                        data-test="theme-screenshot-{{ $theme['key'] }}"
                    >
                @else
                    <div class="flex aspect-[3/2] flex-col items-center justify-center gap-2 bg-zinc-100 text-zinc-400 dark:bg-white/5 dark:text-zinc-500" data-test="theme-placeholder-{{ $theme['key'] }}">
                        <flux:icon name="swatch" variant="outline" class="size-10" />
                        <span class="text-xs">{{ __('hata::themes.no_screenshot') }}</span>
                    </div>
                @endif

                <div class="flex flex-1 flex-col gap-4 p-5">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading level="2" class="break-words">{{ $theme['name'] }}</flux:heading>
                            @if ($isActive)
                                <flux:badge size="sm" :color="$problem === null ? 'green' : 'red'" :icon="$problem === null ? 'check' : 'x-circle'" data-test="theme-active-{{ $theme['key'] }}">{{ __('hata::themes.active') }}</flux:badge>
                            @endif
                        </div>

                        @if ($theme['version'] !== null || $theme['author'] !== null)
                            <flux:text size="sm" variant="subtle">
                                {{ collect([
                                    $theme['version'] !== null ? __('hata::themes.version', ['version' => $theme['version']]) : null,
                                    $theme['author'] !== null ? __('hata::themes.author', ['author' => $theme['author']]) : null,
                                ])->filter()->implode(' · ') }}
                            </flux:text>
                        @endif

                        @if ($theme['description'] !== null)
                            <flux:text size="sm" class="pt-1">{{ $theme['description'] }}</flux:text>
                        @endif
                    </div>

                    @if ($problem !== null)
                        <flux:callout variant="danger" icon="x-circle" data-test="theme-broken-{{ $theme['key'] }}">
                            <flux:callout.heading>{{ __($theme['broken'] !== null ? 'hata::themes.broken.heading' : 'hata::themes.failed.heading') }}</flux:callout.heading>
                            <flux:callout.text><span class="font-mono text-xs break-words">{{ $problem }}</span></flux:callout.text>
                        </flux:callout>
                    @elseif ($theme['fallbacks'] === [])
                        <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400" data-test="theme-covers-all-{{ $theme['key'] }}">
                            <flux:icon name="check-circle" variant="mini" class="size-5 shrink-0 text-green-600 dark:text-green-400" />
                            {{ __('hata::themes.fallbacks.none') }}
                        </div>
                    @else
                        <div class="space-y-2">
                            <flux:text size="sm" class="font-medium">{{ __('hata::themes.fallbacks.heading') }}</flux:text>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($theme['fallbacks'] as $kind)
                                    <flux:badge size="sm" data-test="theme-fallback-{{ $theme['key'] }}-{{ $kind }}">{{ __("hata::themes.kinds.{$kind}") }}</flux:badge>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @php $previewable = $theme['previewable'] && ($previewing['key'] ?? null) !== $theme['key']; @endphp
                    @if ($theme['settingsUrl'] !== null || $activatable || $previewable)
                        <div class="mt-auto flex flex-wrap justify-end gap-2">
                            @if ($theme['settingsUrl'] !== null)
                                <flux:button size="sm" icon="adjustments-horizontal" :href="$theme['settingsUrl']" wire:navigate data-test="theme-settings-{{ $theme['key'] }}">
                                    {{ __('hata::themes.actions.settings') }}
                                </flux:button>
                            @endif

                            @if ($previewable)
                                <form method="POST" action="{{ route('admin.themes.preview.start') }}">
                                    @csrf
                                    <input type="hidden" name="key" value="{{ $theme['key'] }}">
                                    <flux:button size="sm" type="submit" icon="eye" data-test="theme-preview-{{ $theme['key'] }}">
                                        {{ __('hata::themes.actions.preview') }}
                                    </flux:button>
                                </form>
                            @endif

                            @if ($activatable)
                                <flux:button size="sm" variant="primary" wire:click="confirmActivate('{{ $theme['key'] }}')" data-test="theme-activate-{{ $theme['key'] }}">
                                    {{ __('hata::themes.actions.activate') }}
                                </flux:button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @if ($themes === [])
        <flux:text size="sm" variant="subtle" data-test="themes-empty">{{ __('hata::themes.empty') }}</flux:text>
    @endif

    {{-- Asset links --}}
    <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-white/10 dark:bg-zinc-900" data-test="themes-asset-links">
        <div class="flex items-start gap-4">
            <div class="{{ $iconClasses }}"><flux:icon name="link" variant="outline" class="size-5" /></div>
            <div class="min-w-0 flex-1">
                <flux:heading level="2">{{ __('hata::themes.links.title') }}</flux:heading>
                <flux:text size="sm" class="mt-1">{{ __('hata::themes.links.description') }}</flux:text>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            @if ($links === null)
                <flux:text size="sm" variant="subtle" data-test="themes-links-status">{{ __('hata::themes.links.no_theme') }}</flux:text>
            @elseif (! $links['hasAssets'])
                <flux:text size="sm" variant="subtle" data-test="themes-links-status">{{ __('hata::themes.links.no_assets', ['name' => $active['name']]) }}</flux:text>
            @elseif ($links['linked'])
                <div class="flex items-center gap-2 text-sm text-green-800 dark:text-green-300" data-test="themes-links-status">
                    <flux:icon name="check-circle" variant="mini" class="size-5 shrink-0" />
                    {{ __('hata::themes.links.linked', ['name' => $active['name']]) }}
                </div>
            @else
                <flux:text size="sm" data-test="themes-links-status">{{ __('hata::themes.links.not_linked', ['name' => $active['name']]) }}</flux:text>
            @endif

            <flux:button size="sm" icon="link" wire:click="linkAssets" data-test="themes-link-assets">
                {{ __('hata::themes.links.button') }}
            </flux:button>
        </div>

        @if ($servedByApp)
            <flux:callout icon="information-circle" variant="secondary" data-test="themes-links-served-by-app">
                <flux:callout.text>{{ __('hata::themes.links.served_by_app') }}</flux:callout.text>
            </flux:callout>
        @endif
    </div>

    <x-hata::confirm-modal
        wire:model.self="showActivateModal"
        wire:close="cancelActivate"
        :heading="__('hata::themes.confirm.heading')"
        :confirm-label="__('hata::themes.confirm.submit')"
        variant="primary"
        :confirm-action="'activate('.\Illuminate\Support\Js::from((string) $confirming).')'"
    >
        {{ $confirming === '' ? __('hata::themes.confirm.builtin_text') : __('hata::themes.confirm.text', ['name' => (string) $confirmingName]) }}
    </x-hata::confirm-modal>
</x-hata::admin.content>
