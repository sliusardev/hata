{{--
    A card of the record form, or a section of a page's form, in a flyout, opened by its button in the page header, before Save
    (partials/admin/resources/form): a side card a resource sends there (`publicationPlacement()`, `languagePlacement()`
    or `addressPlacement()` on `modal`), a Section sent `inModal()`, or a module's form card in the `modal` area.
    Drawn inside the form (`record-form`, `page-form`) and the `adminForm` scope, so the card's fields are the form's: its Save
    saves them, Enter and Ctrl/Cmd+S submit it, the leave-page warning counts them; "Done" only closes the flyout,
    and closing keeps what was typed (`data-record-side` marks it so for Ctrl/Cmd+S, which another open dialog blocks).
    Opening and closing make no request. After a refused save with an error of the
    card (`$errorKeys`) the flyout opens itself: a small keyed marker drawn only then (its key holds `formErrorRound`,
    so each failed save opens it again), before `adminForm` scrolls to the error. The card is the same partial as in
    its column, given `inModal`: no frame and no folding, its heading the flyout's.

    Receives $name (`publication`, `language`, `address`, `section-<n>` (`<n>` the section's place among the form's
    `inModal()` sections, shown or not), `card-<key>`), $view (the card's partial),
    $data (its variables), $errorKeys and optionally $width (the flyout's width from `md` up: a side card's
    `md:w-[26rem]` by default; a section's wider, as its fields may stand in columns).
--}}
@php
    $sideModal = 'record-side-'.$name;
    $width ??= 'md:w-[26rem]';
@endphp
@if ($errorKeys !== [])
    <span hidden wire:key="{{ $sideModal }}-errors-{{ $this->formErrorRound }}-{{ md5(implode('|', $errorKeys)) }}" x-init="$flux.modal(@js($sideModal)).show()"></span>
@endif
<flux:modal :name="$sideModal" variant="flyout" class="w-full {{ $width }}" wire:key="{{ $sideModal }}" data-record-side data-test="side-modal-{{ $name }}">
    <div class="flex min-h-full flex-col gap-6">
        @include($view, [...$data, 'inModal' => true])
        <div class="mt-auto flex justify-end pt-2">
            <flux:modal.close>
                <flux:button type="button" variant="primary" data-test="side-modal-done">{{ __('hata::resources.form.side_modal.done') }}</flux:button>
            </flux:modal.close>
        </div>
    </div>
</flux:modal>
