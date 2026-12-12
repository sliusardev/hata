{{--
    A list of checkboxes (Hata\Forms\Components\CheckboxList). Receives $field, $model (`data.<name>`, a list of the
    checked values), $readOnly, $fieldLabel, $optionLabel, $record (null on a create form) and $context. The options are
    read once per render (one query for a relationship field); a fixed option's label is translated (or read by
    $optionLabel), a related record's printed as it is. An option disableOptionWhen() disables is drawn disabled, with
    its description (descriptions()) under it; columns() lays the options out in a grid, bulkToggleable() adds
    "Select all".
--}}
@php
    $record ??= null;
    $context ??= null;
    $checkboxOptions = $field->getOptions($record, $context);
    $disabledOptions = $readOnly ? [] : $field->disabledValues($checkboxOptions, $record, $context);
    $optionDescriptions = $field->getDescriptions($record, $context);
    $translatesLabels = ! $field->isRelationship();
@endphp
@if ($checkboxOptions === [])
    <flux:field>
        <flux:label>{{ $fieldLabel ?? $field->labelText() }}</flux:label>
        <flux:text>{{ __('hata::forms.checkbox_list.empty') }}</flux:text>
    </flux:field>
@else
    <flux:checkbox.group wire:model="{{ $model }}" :label="($fieldLabel ?? $field->labelText())" :description:trailing="$field->getHelperText()" :disabled="$readOnly" class="{{ $field->gridClasses() }}" data-test="checkbox-list">
        @if ($field->isBulkToggleable && ! $readOnly && count($checkboxOptions) > 1)
            <flux:checkbox.all :label="__('hata::forms.checkbox_list.all')" class="col-span-full" data-test="checkbox-list-all" />
        @endif
        @foreach ($checkboxOptions as $optionValue => $optionText)
            <flux:checkbox
                wire:key="{{ $model }}-{{ $optionValue }}"
                :value="(string) $optionValue"
                :label="$translatesLabels ? (isset($optionLabel) ? $optionLabel($optionText) : __($optionText)) : $optionText"
                :description="isset($optionDescriptions[$optionValue]) ? __($optionDescriptions[$optionValue]) : null"
                :disabled="$readOnly || in_array((string) $optionValue, $disabledOptions, true)"
            />
        @endforeach
    </flux:checkbox.group>
@endif
