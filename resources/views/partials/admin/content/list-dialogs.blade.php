{{-- Blocks list only; removed in roadmap item 7. --}}
{{-- The confirmation dialogs of a list of records (ListsEntries). Needs $trashDays. --}}
<x-hata::confirm-modal
    wire:model.self="showTrashModal"
    :heading="__('hata::content.list.trash.title')"
    :confirm-label="__('hata::content.list.trash.submit')"
    confirm-action="trash"
>
    @if ($trashingChildren > 0)
        {{ trans_choice('hata::content.list.trash.confirm_children', $trashingChildren, ['title' => $this->trashingEntry?->title]) }}
    @else
        {{ trans_choice('hata::content.list.trash.confirm', $trashDays, ['title' => $this->trashingEntry?->title]) }}
    @endif
</x-hata::confirm-modal>

<x-hata::confirm-modal
    wire:model.self="showDeleteModal"
    :heading="__('hata::content.list.delete.title')"
    :confirm-label="__('hata::content.list.delete.submit')"
    confirm-action="deleteForGood"
>
    @if ($deletingChildren > 0)
        {{ trans_choice('hata::content.list.delete.confirm_children', $deletingChildren, ['title' => $this->deletingEntry?->title]) }}
    @else
        {{ __('hata::content.list.delete.confirm', ['title' => $this->deletingEntry?->title]) }}
    @endif
</x-hata::confirm-modal>

<x-hata::confirm-modal
    wire:model.self="showBulkModal"
    :heading="$bulkAction === 'trash' ? __('hata::content.list.trash.title') : ($bulkAction === 'empty' ? __('hata::content.list.bulk.empty_title') : __('hata::content.list.delete.title'))"
    :confirm-label="$bulkAction === 'trash' ? __('hata::content.list.trash.submit') : ($bulkAction === 'empty' ? __('hata::content.list.bulk.empty_trash') : __('hata::content.list.delete.submit'))"
    confirm-action="runBulk"
    data-test="bulk-modal"
>
    @if ($bulkAction === 'trash')
        {{ trans_choice('hata::content.list.bulk.trash_confirm', $bulkCount, ['days' => $trashDays]) }}
    @elseif ($bulkAction === 'empty')
        {{ trans_choice('hata::content.list.bulk.empty_confirm', $bulkCount) }}
        {{-- A list whose filters do not all narrow the emptying (the Blocks list) says what does. --}}
        @if (method_exists($this, 'emptyTrashScope'))
            <span class="mt-2 block" data-test="empty-trash-scope">{{ $this->emptyTrashScope() }}</span>
        @endif
    @else
        {{ trans_choice('hata::content.list.bulk.delete_confirm', $bulkCount) }}
    @endif
</x-hata::confirm-modal>

@include('hata::partials.admin.lists.action-confirm')
