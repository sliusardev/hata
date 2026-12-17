{{--
    The inside of one registered form card (partials/admin/forms/cards): an information card's view with $record and
    $context, or an extension's view in a fieldset (disabled on a read-only form) with $key, $field, $errorName and
    $values. Receives what partials/admin/forms/cards holds for the card ($formCard, $cardKey, $formExtensions, …).
--}}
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
