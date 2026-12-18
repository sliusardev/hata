{{-- The list's bulk actions (Hata\Actions\BulkAction: the `bulk` placement) as buttons of its selection bar. Needs the HasListExtensions trait. --}}
@php
    $bulkContext = $this->listActionContext('bulk');
@endphp
@foreach ($this->visibleActionsIn('bulk', $bulkContext) as $bulkItem)
    @if ($bulkItem instanceof \Hata\Actions\ActionGroup)
        <x-hata::actions.group :group="$bulkItem" :context="$bulkContext" wire:key="bulk-group-{{ $loop->index }}" />
    @else
        <x-hata::actions.button :action="$bulkItem" :context="$bulkContext" wire:key="bulk-action-{{ $bulkItem->getName() }}" data-test="bulk-action-{{ $bulkItem->getName() }}" />
    @endif
@endforeach
