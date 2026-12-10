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
    // Asked only for an empty page: whether the resource has no record at all, or the search and filters hide them.
    $nothingYet = $records->isEmpty() && ! $filtered && ! $this->hasAnyRecords;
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

    @include('hata::partials.admin.lists.table', [
        'columns' => $this->listColumns,
        'records' => $records,
        'context' => $this->listContext(),
        'sortBy' => $this->sortColumn(),
        'direction' => $this->sortDirection(),
        'selectable' => $this->listBulkActions !== [],
        'searchable' => $this->searchable,
        'rowUrl' => $this->rowUrl(),
        'linkColumn' => $this->linkColumn(),
        'rowLabel' => $resource->getRecordTitle(...),
        'filtered' => $filtered,
        'emptyIcon' => $nothingYet ? $resource->navigationIcon() : 'magnifying-glass',
        'emptyHeading' => $nothingYet ? __('hata::resources.list.empty.title') : __('hata::resources.list.no_results.title'),
        'emptyText' => $nothingYet ? __('hata::resources.list.empty.description') : __('hata::resources.list.no_results.description'),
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
