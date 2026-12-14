<?php

use Hata\Livewire\Admin\BlockListPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends BlockListPage {
    public function render(): mixed
    {
        return $this->view()->title(__('hata::navigation.blocks'));
    }
}; ?>

@php
    $counts = $this->counts;
    $abilities = $this->abilities;
    $typeAbilities = $this->typeAbilities;
    $blockTypes = $this->blockTypes;
    $listedTypes = $this->listedTypes();
    $inTrash = $tab === 'trash';
    // A block type without a status (rare) has no status tabs; the list shows them while one listed type has one.
    $publishes = array_any($listedTypes, fn ($listed) => $listed->supports('publication'));
    // A flat list of several types: no tree, no terms, no home page, no address and no thumbnail on a row.
    $indent = false;
    $taxonomies = [];
    $homeGroupId = null;
    $routable = false;
    $hasImage = false;
    $showTranslations = $this->multilingual && ! $inTrash;
    $activeCodes = app(Hata\Support\Localization\ContentLocales::class)->activeCodes();
    $timezone = config('hata.panel.timezone');
    $trashDays = (int) config('hata.content.trash_days');
    $selectable = $abilities['edit'] || $abilities['delete'] || $this->listBulkActions !== [];
    $listContext = $this->listContext();
    $checkbox = 'hata-checkbox';
    $creatable = $this->creatableTypes;
    $narrowedType = $type !== '' ? ($blockTypes[$type] ?? null) : null;
@endphp

<x-hata::admin.content
    section="blocks"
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
            <flux:heading size="xl" level="1">{{ __('hata::navigation.blocks') }}</flux:heading>
            <flux:subheading>{{ __('hata::blocks.list.description') }}</flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-hata::admin.content-width-toggle />
            @include('hata::partials.admin.blocks.create', ['types' => $creatable, 'narrowed' => $type])
        </div>
    </div>

    @include('hata::partials.admin.blocks.tabs', ['current' => 'all'])

    @include('hata::partials.admin.content.list-tabs', ['label' => __('hata::blocks.tabs.all')])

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

        @if (count($blockTypes) > 1)
            <x-hata::admin.searchable-select class="w-full sm:max-w-52">
                <flux:select wire:model.live="type" :aria-label="__('hata::blocks.list.columns.type')" data-test="list-type">
                    <flux:select.option value="">{{ __('hata::blocks.list.type_all') }}</flux:select.option>
                    @foreach ($blockTypes as $typeKey => $blockType)
                        <flux:select.option :value="$typeKey" wire:key="type-{{ $typeKey }}">{{ $blockType->pluralModelLabel() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </x-hata::admin.searchable-select>
        @endif

        <x-hata::admin.searchable-select class="w-full sm:max-w-52">
            <flux:select wire:model.live="position" :aria-label="__('hata::blocks.placement.position')" data-test="list-position">
                <flux:select.option value="">{{ __('hata::blocks.list.position_all') }}</flux:select.option>
                @foreach ($this->positionOptions as $positionKey => $positionLabel)
                    <flux:select.option :value="(string) $positionKey" wire:key="position-{{ $positionKey }}">{{ $positionLabel }}</flux:select.option>
                @endforeach
            </flux:select>
        </x-hata::admin.searchable-select>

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

        @include('hata::partials.admin.lists.filters')

        @if ($inTrash && $abilities['delete'] && $counts['trash'] > 0)
            <flux:button variant="danger" size="sm" icon="trash" x-on:click="$wire.confirmBulk('empty')" class="sm:ms-auto" data-test="empty-trash">
                {{ __('hata::content.list.bulk.empty_trash') }}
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
            <x-hata::admin.empty-state :icon="$narrowedType?->navigationIcon() ?? 'rectangle-group'" :heading="__('hata::blocks.list.empty.title')" :description="__('hata::blocks.list.empty.description')">
                @if ($creatable !== [])
                    <div class="mt-4">
                        @include('hata::partials.admin.blocks.create', ['types' => $creatable, 'narrowed' => $type, 'size' => 'sm'])
                    </div>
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
