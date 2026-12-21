{{--
    The registered form cards of one area of a form (Hata\Support\Admin\Forms\FormCards), each in Hata's card frame.

    Receives:
    - $cards     the cards the form shows (FormCards::for()), in order;
    - $area      the area drawn here: top, main, side-top, side or modal;
    - $frame     the card frame's classes, the form's own;
    - $values    every card's values, by card key (on registration the old input, so a select can mark its option);
    - $livewire  whether the inputs bind with wire:model (else they are posted by name, with the old input);
    - $readOnly  whether the form is read-only: the card's inputs are disabled;
    - $bare      whether to draw the card without a frame (the profile and registration forms, whose fields are bare);
    - $record    the form's record, null on a create form;
    - $context   the form's FormContext;
    - $inModal   whether the card is drawn in its flyout (a `modal` card on a record form, partials/admin/resources/side-modal):
                 no frame and no folding, its heading the flyout's.

    A card with a `heading` is drawn by <x-hata::admin.collapsible-card>: Hata's heading (its icon and description), which
    folds the card unless `collapsible: false` (on a Livewire form only), kept folded or open in the browser, opening
    when an error of the card appears; without one the card's view draws its own heading. A card's view gets $key, $field (Closure(string): ComponentAttributeBag), $errorName (Closure(string): string) and
    $values (its own). An information card's view (FormCard::info()) gets $record and $context.
--}}
@php
    $formExtensions = app(Hata\Support\Admin\Forms\FormExtensions::class);
@endphp
@foreach ($cards as $formCard)
    @continue($formCard->area !== $area)
    @php
        $cardKey = $formCard->key;
        $cardHeading = $formCard->heading !== null ? Hata\Support\Translation\VendorTranslations::label($formCard->heading) : null;
        $cardFolds = $cardHeading !== null && $formCard->collapsible && $livewire && ! ($bare ?? false) && ! ($inModal ?? false);
        // the card's error keys: a folded card holding one opens
        $cardErrors = $cardFolds ? array_values(array_filter($errors->keys(), fn (string $errorKey): bool => str_starts_with($errorKey, "extensions.{$cardKey}."))) : [];
    @endphp
    @if ($cardHeading !== null)
        <x-hata::admin.collapsible-card
            :heading="$cardHeading"
            :icon="$formCard->icon"
            :description="$formCard->description !== null ? Hata\Support\Translation\VendorTranslations::label($formCard->description) : null"
            :collapsible="$cardFolds"
            :store-key="$cardFolds ? $this->collapseStoreKey('card.'.$cardKey) : null"
            :error-keys="$cardErrors"
            :class="($bare ?? false) || ($inModal ?? false) ? '' : $frame.' p-5'"
            :wire:key="$livewire ? 'form-card-'.$cardKey : null"
            :data-test="'form-card-'.$cardKey"
        >
            @include('hata::partials.admin.forms.card-body')
        </x-hata::admin.collapsible-card>
    @else
        <div @class([$frame.' p-5' => ! ($bare ?? false)]) @if ($livewire) wire:key="form-card-{{ $cardKey }}" @endif data-test="form-card-{{ $cardKey }}">
            @include('hata::partials.admin.forms.card-body')
        </div>
    @endif
@endforeach
