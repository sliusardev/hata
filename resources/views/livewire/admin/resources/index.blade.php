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
    $isGroup = $resource instanceof \Hata\Resources\ResourceGroup;
    $canCreate = $abilities['create'] && $resource->hasPage('create');
    // a group's own control (`createMembers()`): its members' create pages
    $createMembers = $isGroup ? $this->createMembers : [];
    $tabs = $this->tabs();
    $trashes = $resource->trashes();
    $trashDays = (int) config('hata.content.trash_days');
    [$headerWidgets, $footerWidgets] = $this->widgetGrids();
@endphp

<x-hata::admin.content :width="$resource->contentWidth()" class="space-y-6">
    <x-hata::admin.page-header
        :heading="$resource->pluralModelLabel()"
        :description="$records->total() > 0 ? trans_choice('hata::resources.list.count', $records->total()) : null"
    >
        @if ($createMembers !== [])
            <x-slot:actions>
                @include('hata::partials.admin.resources.group-create', ['members' => $createMembers, 'group' => $resource, 'narrowed' => $this->narrowedMember()])
            </x-slot:actions>
        @elseif ($canCreate)
            <x-slot:actions>
                <flux:button variant="primary" icon="plus" :href="$resource->getUrl('create')" wire:navigate data-test="create-record">
                    {{ __('hata::resources.list.create') }}
                </flux:button>
            </x-slot:actions>
        @endif
    </x-hata::admin.page-header>

    @if ($headerWidgets !== null)
        {{ $headerWidgets->render() }}
    @endif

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

    @if ($footerWidgets !== null)
        {{ $footerWidgets->render() }}
    @endif

    @php
        $deletingRecord = $this->deletingRecord;
        $deletingTitle = $deletingRecord !== null ? $resource->getRecordTitle($deletingRecord) : '';
        // why this record may not be deleted (`Resource::deletionDenial()`): the dialog says so and offers no confirm
        $deletingDenial = $deletingRecord !== null && $showDeleteModal ? app(\Hata\Actions\Resources\DeleteRecord::class)->denial(auth()->user(), $resource, $deletingRecord) : null;
    @endphp
    <x-hata::confirm-modal
        wire:model.self="showDeleteModal"
        :heading="$trashes ? __('hata::resources.trash.move_heading') : __('hata::resources.actions.delete_heading')"
        :confirm-label="$trashes ? __('hata::resources.trash.move') : __('hata::resources.actions.delete')"
        confirm-action="deleteRecord({{ \Illuminate\Support\Js::from($deletingId ?? 0) }})"
        :confirmable="$deletingDenial === null"
        data-test="delete-record-modal"
    >
        @if ($deletingDenial !== null)
            <span data-test="delete-denial">{{ $deletingDenial }}</span>
        @else
            {{ $trashes ? trans_choice('hata::resources.trash.move_confirm', $trashDays, ['title' => $deletingTitle]) : __('hata::resources.actions.delete_confirm', ['title' => $deletingTitle]) }}
            @if ($showDeleteModal && $this->deletingDescendants > 0)
                <span data-test="delete-descendants">{{ trans_choice('hata::resources.trash.with_descendants', $this->deletingDescendants) }}</span>
            @endif
        @endif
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
                @if ($isGroup && ($emptyScope = $resource->emptyTrashScope($this->listContext())) !== null)
                    <span data-test="empty-trash-scope">{{ $emptyScope }}</span>
                @endif
            @endif
        </x-hata::confirm-modal>
    @endif
</x-hata::admin.content>
