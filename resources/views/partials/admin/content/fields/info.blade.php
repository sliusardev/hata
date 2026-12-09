{{--
    A Placeholder (Hata\Forms\Components\Placeholder): information among the form's fields, with no input. Receives $field, and $record
    (null on a create form) and $context (the form's FormContext), which a Blade view of its own gets. On a resource's
    form $fieldLabel is its heading (ResourceForm::headingFor(), null when there is none); elsewhere its label() is.
--}}
@php
    $infoHeading = isset($fieldLabel) ? $fieldLabel : $field->heading();
@endphp
@if ($field->bladeView !== null)
    <div class="space-y-2" data-test="info-{{ $field->name }}">
        @if ($infoHeading !== null)
            <flux:heading>{{ $infoHeading }}</flux:heading>
        @endif
        @include($field->bladeView, ['record' => $record ?? null, 'context' => $context ?? null])
    </div>
@else
    <flux:callout icon="information-circle" data-test="info-{{ $field->name }}">
        @if ($infoHeading !== null)
            <flux:callout.heading>{{ $infoHeading }}</flux:callout.heading>
        @endif
        <flux:callout.text>{{ $field->contentFor($record ?? null, $context ?? null) }}</flux:callout.text>
    </flux:callout>
@endif
