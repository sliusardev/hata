{{--
    The confirmation dialogs of a list's registered row and bulk actions, worded by the page (`rowActionDialog`,
    `bulkActionDialog`: a row action's question names the record). Needs the HasListExtensions trait.
--}}
@if ($this->listRowActions !== [])
    @php($rowDialog = $this->showRowActionModal ? $this->rowActionDialog : null)
    <x-hata::confirm-modal
        wire:model.self="showRowActionModal"
        :heading="$rowDialog['heading'] ?? ''"
        :confirm-label="$rowDialog['confirm'] ?? ''"
        confirm-action="runPendingRowAction"
        data-test="row-action-modal"
    >
        {{ $rowDialog['description'] ?? '' }}
    </x-hata::confirm-modal>
@endif
@if ($this->listBulkActions !== [])
    @php($bulkDialog = $this->showBulkActionModal ? $this->bulkActionDialog : null)
    <x-hata::confirm-modal
        wire:model.self="showBulkActionModal"
        :heading="$bulkDialog['heading'] ?? ''"
        :confirm-label="$bulkDialog['confirm'] ?? ''"
        confirm-action="runPendingBulkAction"
        data-test="bulk-action-modal"
    >
        {{ $bulkDialog['description'] ?? '' }}
    </x-hata::confirm-modal>
@endif
