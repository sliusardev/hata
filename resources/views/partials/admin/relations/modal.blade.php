{{--
    A relation manager's dialogs (Hata\Resources\RelationManagers\Concerns\HasActionModal): the flyout of its
    automatic create, edit, attach and associate, with the form (`data`, the manager's own form() or the related
    resource's, the tie to the parent left out) and a many-to-many's pivot fields (`pivot`) under it, Cancel and Save;
    and the confirmation of a header action that asks first. Nothing of the form is drawn while the flyout is closed.
--}}
@if ($this->modalAction !== '')
    @php
        $modalForm = $this->form;
        $modalRecord = $this->formRecord();
        $pivotForm = $this->pivotFormInstance();
        $hasForm = $this->modalHasForm();
        $modalCard = 'space-y-6';
    @endphp
@endif
<flux:modal wire:model.self="showActionModal" variant="flyout" class="w-full md:w-[32rem]" data-test="relation-modal">
    @if ($this->modalAction !== '')
        <form wire:submit="save" class="flex min-h-full flex-col gap-6" novalidate data-test="relation-modal-form">
            <div class="space-y-1">
                <flux:heading size="lg">{{ $this->modalHeading() }}</flux:heading>
                @if (in_array($this->modalAction, ['create', 'edit'], true))
                    <flux:text>{{ __('hata::resources.relations.modal.of', ['title' => $this->owner()->getRecordTitle($this->ownerRecord())]) }}</flux:text>
                @endif
            </div>

            @if ($hasForm)
                <div class="space-y-6" data-test="relation-modal-fields">
                    @include('hata::partials.admin.forms.fields', ['form' => $modalForm, 'column' => 'main', 'record' => $modalRecord, 'card' => $modalCard, 'bare' => true, 'keyPrefix' => 'relation-modal-'.$this->modalAction])
                </div>
            @endif

            @if ($pivotForm !== null)
                <div @class(['space-y-6', 'border-t border-zinc-200 pt-6 dark:border-zinc-700' => $hasForm]) data-test="relation-modal-pivot">
                    @if ($hasForm)
                        <flux:heading size="sm" class="text-zinc-500 dark:text-zinc-400">{{ __('hata::resources.relations.modal.pivot') }}</flux:heading>
                    @endif
                    @include('hata::partials.admin.forms.fields', ['form' => $pivotForm, 'column' => 'main', 'record' => $modalRecord, 'card' => $modalCard, 'bare' => true, 'images' => [], 'keyPrefix' => 'relation-modal-pivot'])
                </div>
            @endif

            <div class="mt-auto flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">{{ __('hata::common.actions.cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save" data-test="relation-modal-save">
                    {{ in_array($this->modalAction, ['attach', 'associate'], true) ? __('hata::resources.relations.actions.'.$this->modalAction) : __('hata::forms.save') }}
                </flux:button>
            </div>
        </form>
    @endif
</flux:modal>

@if ($this->headerActionKey !== null)
    @php($pendingHeader = $this->pendingHeaderAction())
    <x-hata::confirm-modal
        wire:model.self="showHeaderActionModal"
        :heading="$pendingHeader !== null ? Hata\Support\Translation\VendorTranslations::label($pendingHeader->modalHeading ?? $pendingHeader->label) : ''"
        :confirm-label="$pendingHeader !== null ? Hata\Support\Translation\VendorTranslations::label($pendingHeader->modalSubmitActionLabel ?? $pendingHeader->label) : ''"
        confirm-action="runPendingHeaderAction"
        :variant="$pendingHeader?->danger ? 'danger' : 'primary'"
        data-test="relation-header-action-modal"
    >
        {{ $pendingHeader !== null && is_string($pendingHeader->modalDescription) ? Hata\Support\Translation\VendorTranslations::label($pendingHeader->modalDescription) : __('hata::resources.relations.confirm.header') }}
    </x-hata::confirm-modal>
@endif
