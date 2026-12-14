<?php

use Hata\Livewire\Admin\EntryListPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends EntryListPage {
    public function render(): mixed
    {
        return $this->view()->title($this->contentType->pluralModelLabel());
    }
}; ?>

@php
    $contentType = $this->contentType;
    $counts = $this->counts;
    $abilities = $this->abilities;
    $typeAbilities = $this->typeAbilities;
    $inTrash = $tab === 'trash';
    // Only the full tree is indented: a status tab or a filter (a registered one too) can hide a row's parent.
    $indent = $this->listQuery->isTree() && $tab === 'all' && trim($search) === '' && $termFilter === [] && ! $this->hasListFilterValue();
    // A term is always published and has no author: its list has no status tabs and columns, and counts its records.
    $publishes = $contentType->supports('publication');
    $taxonomies = $this->taxonomies;
    $showTranslations = $this->multilingual && ! $inTrash;
    $activeCodes = app(Hata\Support\Localization\ContentLocales::class)->activeCodes();
    $timezone = config('hata.panel.timezone');
    $trashDays = (int) config('hata.content.trash_days');
    $homeGroupId = $this->homeGroupId;
    $selectable = $abilities['edit'] || $abilities['delete'] || $this->listBulkActions !== [];
    $listContext = $this->listContext();
    $checkbox = 'hata-checkbox';
    // A block has no address (nothing to view) and no image.
    $routable = $contentType->routable();
    $hasImage = $contentType->supports('image');
@endphp

<x-hata::admin.content
    :width="$contentType->contentWidth()"
    class="space-y-6"
    x-data="{
        pageIds() { return [...$el.querySelectorAll('[data-row-check]')].map((box) => box.value) },
        allPicked() { const ids = this.pageIds(); return ids.length > 0 && ids.every((id) => $wire.selected.includes(id)) },
        somePicked() { const ids = this.pageIds(); return ids.some((id) => $wire.selected.includes(id)) && ! this.allPicked() },
        pickAll(on) { $wire.selected = on ? this.pageIds() : [] },
    }"
>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $contentType->pluralModelLabel() }}</flux:heading>
            <flux:subheading>{{ $contentType->description() }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-hata::admin.content-width-toggle />
            @if ($abilities['create'])
                <flux:button variant="primary" icon="plus" :href="$this->contentType->getUrl('create')" wire:navigate data-test="create-entry">
                    {{ $contentType->createLabel() }}
                </flux:button>
            @endif
        </div>
    </div>

    @include('hata::partials.admin.content.list-tabs', ['label' => $contentType->pluralModelLabel()])

    <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('hata::content.list.search')"
            :aria-label="__('hata::content.list.search')"
            :maxlength="$this::SEARCH_MAX"
            clearable
            class="sm:max-w-xs"
        />

        @if ($this->multilingual)
            <x-hata::admin.searchable-select class="w-full sm:max-w-52">
                <flux:select wire:model.live="locale" :aria-label="__('hata::content.list.locale')" data-test="list-locale">
                    <flux:select.option value="">{{ __('hata::content.list.locale_all') }}</flux:select.option>
                    @foreach ($this->languages as $language)
                        <flux:select.option :value="$language->code" wire:key="locale-{{ $language->code }}">
                            {{ $language->native }}{{ in_array($language->code, $activeCodes, true) ? '' : ' ('.__('hata::content.list.off').')' }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
        @endif

        {{-- A filter per taxonomy of the type; chosen together they narrow the list to records under all of them. --}}
        @foreach ($this->termFilterOptions as $taxonomyKey => $options)
            <x-hata::admin.searchable-select class="w-full sm:max-w-52" wire:key="term-filter-{{ $taxonomyKey }}">
                <flux:select wire:model.live="termFilter.{{ $taxonomyKey }}" :aria-label="$taxonomies[$taxonomyKey]->pluralModelLabel()" data-test="list-term-{{ $taxonomyKey }}">
                    <flux:select.option value="">{{ __('hata::content.list.term_all', ['taxonomy' => $taxonomies[$taxonomyKey]->pluralModelLabel()]) }}</flux:select.option>
                    @foreach ($options as $option)
                        <flux:select.option :value="(string) $option['id']" wire:key="term-option-{{ $option['id'] }}">{{ $option['label'] }}</flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
        @endforeach

        @include('hata::partials.admin.lists.filters')

        @if ($inTrash && $abilities['delete'] && $counts['trash'] > 0)
            <flux:button variant="danger" size="sm" icon="trash" x-on:click="$wire.confirmBulk('empty')" class="sm:ms-auto" data-test="empty-trash">
                {{ __('hata::content.list.bulk.empty_trash') }}
            </flux:button>
        @endif

        @if ($contentType->hierarchical() && $sort !== '' && ! $inTrash)
            <flux:button variant="ghost" size="sm" icon="bars-3-bottom-left" wire:click="resetSort" class="sm:ms-auto">
                {{ __('hata::content.list.tree_order') }}
            </flux:button>
        @endif
    </div>

    @if ($this->entries->isEmpty())
        @if ($this->isFiltered())
            <x-hata::admin.empty-state icon="magnifying-glass" :heading="__('hata::content.list.no_results.title')" :description="__('hata::content.list.no_results.description')">
                <flux:button size="sm" class="mt-4" wire:click="clearFilters">{{ __('hata::content.list.no_results.clear') }}</flux:button>
            </x-hata::admin.empty-state>
        @elseif ($inTrash)
            <x-hata::admin.empty-state icon="trash" :heading="__('hata::content.list.empty_trash.title')" :description="trans_choice('hata::content.list.empty_trash.description', $trashDays)" />
        @elseif ($tab === 'all' && $counts['all'] === 0)
            <x-hata::admin.empty-state :icon="$contentType->navigationIcon()" :heading="__('hata::content.list.empty.title')" :description="__('hata::content.list.empty.description')">
                @if ($abilities['create'])
                    <flux:button variant="primary" size="sm" icon="plus" class="mt-4" :href="$this->contentType->getUrl('create')" wire:navigate>
                        {{ $contentType->createLabel() }}
                    </flux:button>
                @endif
            </x-hata::admin.empty-state>
        @else
            <x-hata::admin.empty-state icon="funnel" :heading="__('hata::content.list.empty_tab.title')" :description="__('hata::content.list.empty_tab.description')" />
        @endif
    @else
        @include('hata::partials.admin.content.list-table')
    @endif

    @include('hata::partials.admin.content.list-dialogs')
</x-hata::admin.content>
