<?php

use Hata\Livewire\Admin\ResourceListPage;
use Livewire\Attributes\Layout;

new #[Layout('hata::layouts.app')] class extends ResourceListPage {
    public function render(): mixed
    {
        return $this->view()->title($this->resource->pluralLabel());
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

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ $resource->pluralLabel() }}</flux:heading>
            @if ($records->total() > 0)
                <flux:subheading>{{ trans_choice('hata::resources.list.count', $records->total()) }}</flux:subheading>
            @endif
        </div>

        @if ($canCreate)
            <flux:button variant="primary" icon="plus" :href="route('admin.resources.create', ['resource' => $resource->key()])" wire:navigate data-test="create-record">
                {{ __('hata::resources.list.create') }}
            </flux:button>
        @endif
    </div>

    @include('hata::partials.admin.lists.table', [
        'columns' => $this->listColumns,
        'records' => $records,
        'context' => $this->listContext(),
        'sortBy' => $this->sortColumn(),
        'direction' => $this->sortDirection(),
        'selectable' => $this->listBulkActions !== [],
        'searchable' => $this->searchable,
        'rowUrl' => $this->rowUrl(),
        'rowLabel' => $resource->recordTitle(...),
        'filtered' => $filtered,
        'emptyIcon' => $nothingYet ? $resource->icon() : 'magnifying-glass',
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
        {{ __('hata::resources.actions.delete_confirm', ['title' => $this->deletingRecord !== null ? $resource->recordTitle($this->deletingRecord) : '']) }}
    </x-hata::confirm-modal>
</section>
