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
    $canCreate = $abilities['create'] && \Illuminate\Support\Facades\Route::has('admin.resources.create');
    $tabs = $this->tabs();
    $trashes = $resource->trashes();
    $trashDays = (int) config('hata.content.trash_days');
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

    {{ $this->table }}

    @php($deletingTitle = $this->deletingRecord !== null ? $resource->getRecordTitle($this->deletingRecord) : '')
    <x-hata::confirm-modal
        wire:model.self="showDeleteModal"
        :heading="$trashes ? __('hata::resources.trash.move_heading') : __('hata::resources.actions.delete_heading')"
        :confirm-label="$trashes ? __('hata::resources.trash.move') : __('hata::resources.actions.delete')"
        confirm-action="deleteRecord({{ \Illuminate\Support\Js::from($deletingId ?? 0) }})"
        data-test="delete-record-modal"
    >
        {{ $trashes ? trans_choice('hata::resources.trash.move_confirm', $trashDays, ['title' => $deletingTitle]) : __('hata::resources.actions.delete_confirm', ['title' => $deletingTitle]) }}
    </x-hata::confirm-modal>

    @if ($trashes && $abilities['delete'])
        <x-hata::confirm-modal
            wire:model.self="showEmptyTrashModal"
            :heading="__('hata::resources.trash.empty_title')"
            :confirm-label="__('hata::resources.trash.empty')"
            confirm-action="emptyTrash"
            data-test="empty-trash-modal"
        >
            @if ($showEmptyTrashModal)
                {{ trans_choice('hata::resources.trash.empty_confirm', $this->trashCount()) }}
            @endif
        </x-hata::confirm-modal>
    @endif
</x-hata::admin.content>
