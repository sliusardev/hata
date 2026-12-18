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

    @if ($this->showsTabs())
        @include('hata::partials.admin.lists.tabs', [
            'tabs' => $this->tabs(),
            'counts' => $this->counts,
            'active' => $this->openTabKey(),
            'label' => $resource->pluralModelLabel(),
        ])
    @endif

    {{ $this->table }}
</x-hata::admin.content>
