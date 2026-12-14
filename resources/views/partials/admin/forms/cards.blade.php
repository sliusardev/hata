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

    A card's view gets $key, $field (Closure(string): ComponentAttributeBag), $errorName (Closure(string): string) and
    $values (its own). An information card's view (FormCard::info()) gets $record and $context.
--}}
@php
    $formExtensions = app(Hata\Support\Admin\Forms\FormExtensions::class);
@endphp
@foreach ($cards as $formCard)
    @continue($formCard->area !== $area)
    @php
        $cardKey = $formCard->key;
    @endphp
    <div @class([$frame.' p-5' => ! ($bare ?? false)]) @if ($livewire) wire:key="form-card-{{ $cardKey }}" @endif data-test="form-card-{{ $cardKey }}">
        @if ($formCard->isInfo())
            <div class="min-w-0">
                @include($formCard->view, ['record' => $record ?? null, 'context' => $context])
            </div>
        @else
            <fieldset class="min-w-0" @disabled($readOnly ?? false)>
                @include(app($formCard->extension)->view(), [
                    'key' => $cardKey,
                    'field' => fn (string $field) => $formExtensions->field($cardKey, $field, $livewire),
                    'errorName' => fn (string $field): string => "extensions.{$cardKey}.{$field}",
                    'values' => $values[$cardKey] ?? [],
                ])
            </fieldset>
        @endif
    </div>
@endforeach
