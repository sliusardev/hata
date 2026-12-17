{{--
    The registered form cards of one area of a form (Hata\Support\Admin\Forms\FormCards), each in Hata's card frame.

    Receives:
    - $cards     the cards the form shows (FormCards::for()), in order;
    - $area      the area drawn here: top, main, side-top or side;
    - $frame     the card frame's classes, the form's own;
    - $values    every card's values, by card key (on registration the old input, so a select can mark its option);
    - $livewire  whether the inputs bind with wire:model (else they are posted by name, with the old input);
    - $readOnly  whether the form is read-only: the card's inputs are disabled;
    - $bare      whether to draw the card without a frame (the profile and registration forms, whose fields are bare);
    - $record    the form's record, null on a create form;
    - $context   the form's FormContext.

    A card with a `heading` is drawn by <x-hata::admin.collapsible-card>: Hata's heading (its icon and description), which
    folds the card unless `collapsible: false` (on a Livewire form only), kept folded or open in the browser, open while
    the card holds an error; without one the card's view draws its own heading. A card's view gets $key, $field (Closure(string): ComponentAttributeBag), $errorName (Closure(string): string) and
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
        $cardFolds = $cardHeading !== null && $formCard->collapsible && $livewire && ! ($bare ?? false);
        // a card holding an error is drawn open (a new wire:key, so the browser's state is drawn again)
        $cardErrored = $cardFolds && collect($errors->keys())->contains(fn (string $errorKey): bool => str_starts_with($errorKey, "extensions.{$cardKey}."));
    @endphp
    @if ($cardHeading !== null)
        <x-hata::admin.collapsible-card
            :heading="$cardHeading"
            :icon="$formCard->icon"
            :description="$formCard->description !== null ? Hata\Support\Translation\VendorTranslations::label($formCard->description) : null"
            :collapsible="$cardFolds"
            :store-key="$cardFolds ? $this->collapseStoreKey('card.'.$cardKey) : null"
            :errored="$cardErrored"
            :class="($bare ?? false) ? '' : $frame.' p-5'"
            :wire:key="$livewire ? 'form-card-'.$cardKey.($cardErrored ? '-errored' : '') : null"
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
