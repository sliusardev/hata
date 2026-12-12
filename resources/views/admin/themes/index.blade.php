{{--
    The Themes page (Hata\Livewire\Admin\ThemesPage): the shared page header, the preview and active-theme callouts,
    the themes as cards of the shared table (`{{ $this->table }}`: the built-in views first, each card's status from
    `partials/admin/themes/card-status`, Settings, Preview and Activate as record actions with Activate's
    confirmation), the note of an empty themes folder, and the asset links card.
--}}
@php
    $active = $this->active;
    $links = $this->assetLinks;
    $previewing = $this->previewing;
    $iconClasses = 'flex size-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700 dark:bg-white/10 dark:text-zinc-200';
@endphp

<x-hata::admin.content section="themes" natural="7xl" class="space-y-8" data-test="page-themes">
    <x-hata::admin.page-header :heading="$this->title()" :description="__('hata::themes.description')" />

    @if ($previewing !== null)
        <flux:callout icon="eye" variant="secondary" data-test="themes-previewing">
            <flux:callout.heading>{{ __('hata::themes.preview.callout_heading', ['name' => $previewing['name']]) }}</flux:callout.heading>
            <flux:callout.text>{{ __('hata::themes.preview.callout_text') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="app(Hata\Support\Localization\ContentLocales::class)->route('home')" icon="arrow-top-right-on-square">{{ __('hata::themes.preview.open_site') }}</flux:button>
                <form method="POST" action="{{ route('admin.pages.themes.preview.stop') }}">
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

    {{ $this->table }}

    @unless ($this->hasThemes())
        <flux:text size="sm" variant="subtle" data-test="themes-empty">{{ __('hata::themes.empty') }}</flux:text>
    @endunless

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
</x-hata::admin.content>
