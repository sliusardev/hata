{{--
    A side card of the record form in a flyout (a resource's `publicationPlacement()`, `languagePlacement()` or
    `addressPlacement()` on `modal`), opened by its button in the page header, before Save (partials/admin/resources/form).
    Drawn inside `<form id="record-form">` and the `adminForm` scope, so the card's fields are the form's: its Save
    saves them, Enter and Ctrl/Cmd+S submit it, the leave-page warning counts them; "Done" only closes the flyout,
    and closing keeps what was typed. Opening and closing make no request. After a refused save with an error of the
    card (`$errorKeys`) the flyout opens itself: a small keyed marker drawn only then (its key holds `formErrorRound`,
    so each failed save opens it again), before `adminForm` scrolls to the error. The card is the same partial as in
    the side column, given `inModal`: no frame and no folding, its heading the flyout's.

    Receives $name (`publication`, `language`, `address`), $view (the card's partial), $data (its variables) and
    $errorKeys.
--}}
@php
    $sideModal = 'record-side-'.$name;
@endphp
@if ($errorKeys !== [])
    <span hidden wire:key="{{ $sideModal }}-errors-{{ $this->formErrorRound }}-{{ md5(implode('|', $errorKeys)) }}" x-init="$flux.modal(@js($sideModal)).show()"></span>
@endif
<flux:modal :name="$sideModal" variant="flyout" class="w-full md:w-[26rem]" wire:key="{{ $sideModal }}" data-test="side-modal-{{ $name }}">
    <div class="flex min-h-full flex-col gap-6">
        @include($view, [...$data, 'inModal' => true])
        <div class="mt-auto flex justify-end pt-2">
            <flux:modal.close>
                <flux:button type="button" variant="primary" data-test="side-modal-done">{{ __('hata::resources.form.side_modal.done') }}</flux:button>
            </flux:modal.close>
        </div>
    </div>
</flux:modal>
