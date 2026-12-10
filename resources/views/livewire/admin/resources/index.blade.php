<?php

use Hata\Livewire\Admin\ResourceListPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ResourceListPage {
    public function render(): mixed
    {
        return $this->view()->title($this->resource->pluralModelLabel());
    }
}; ?>

@php
    $resource = $this->resource;
    $abilities = $this->abilities;
    $records = $this->records;
    $filtered = $this->isFiltered();
    $canCreate = $abilities['create'] && \Illuminate\Support\Facades\Route::has('admin.resources.create');
    $tabs = $this->tabs();
    // Asked only for an empty page: whether the resource has no record at all, or the search and filters hide them.
    $nothingYet = $records->isEmpty() && ! $filtered && ! $this->hasAnyRecords;
    // The records are elsewhere: another tab holds them.
    $emptyTab = $records->isEmpty() && ! $filtered && ! $nothingYet && $tab !== 'all';
@endphp

<x-hata::admin.content :width="$resource->contentWidth()" class="space-y-6">
    <x-hata::admin.page-header
        :heading="$resource->pluralModelLabel()"
        :description="$records->total() > 0 ? trans_choice('hata::resources.list.count', $records->total()) : null"
    >
        @if ($canCreate)
            <x-slot:actions>
                <flux:button variant="primary" icon="plus" :href="route('admin.resources.create', ['resource' => $resource->key()])" wire:navigate data-test="create-record">
                    {{ __('hata::resources.list.create') }}
                </flux:button>
            </x-slot:actions>
        @endif
    </x-hata::admin.page-header>

    @if ($tabs !== [])
        @include('hata::partials.admin.lists.tabs', [
            'tabs' => $tabs,
            'counts' => $this->counts,
            'tab' => $tab,
            'label' => $resource->pluralModelLabel(),
            'labelPrefix' => 'hata::resources.list.tabs.',
        ])
    @endif

    @include('hata::partials.admin.lists.table', [
        'columns' => $this->listColumns,
        'records' => $records,
        'context' => $this->listContext(),
        'sortBy' => $this->sortColumn(),
        'direction' => $this->sortDirection(),
        'selectable' => $this->listBulkActions !== [],
        'searchable' => $this->searchable,
        'rowUrl' => $this->rowUrl(),
        'rowLabel' => $resource->getRecordTitle(...),
        'filtered' => $filtered,
        'emptyIcon' => $nothingYet || $emptyTab ? $resource->navigationIcon() : 'magnifying-glass',
        'emptyHeading' => match (true) { $nothingYet => __('hata::resources.list.empty.title'), $emptyTab => __('hata::resources.list.empty_tab.title'), default => __('hata::resources.list.no_results.title') },
        'emptyText' => match (true) { $nothingYet => __('hata::resources.list.empty.description'), $emptyTab => __('hata::resources.list.empty_tab.description'), default => __('hata::resources.list.no_results.description') },
    ])

    <x-hata::confirm-modal
        wire:model.self="showDeleteModal"
        :heading="__('hata::resources.actions.delete_heading')"
        :confirm-label="__('hata::resources.actions.delete')"
        confirm-action="deleteRecord({{ (int) $deletingId }})"
        data-test="delete-record-modal"
    >
        {{ __('hata::resources.actions.delete_confirm', ['title' => $this->deletingRecord !== null ? $resource->getRecordTitle($this->deletingRecord) : '']) }}
    </x-hata::confirm-modal>
</x-hata::admin.content>
