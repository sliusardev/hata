{{--
    A choice of fixed options of a content type. Receives $field, $model (the form property) and $readOnly. Option
    labels may be translation keys; the empty choice is the field's placeholder, else "None"; the hint is drawn below;
    the dropdown searches as the field's searchable() says (decision 98). Optional: $fieldLabel (the label as shown) and
    $optionLabel (a closure translating an option's label), for a form whose labels are not the site's translations (a
    theme's settings). The options disableOptionWhen() names are drawn disabled.
--}}
@php($disabledOptions = $field instanceof Hata\Forms\Components\Select ? $field->disabledValues($record ?? null, $context ?? null) : [])
<x-hata::admin.searchable-select :searchable="$field->searchableOptions ?? null">
    <flux:select wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description:trailing="$field->getHelperText()" :disabled="$readOnly" class="max-w-xs">
        <flux:select.option value="">{{ (method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null) ?? __('hata::content.form.select_none') }}</flux:select.option>
        @foreach ($field->options as $value => $optionKey)
            <flux:select.option :value="$value" :disabled="in_array((string) $value, $disabledOptions, true)" wire:key="{{ $model }}-{{ $value }}">{{ isset($optionLabel) ? $optionLabel($optionKey) : __($optionKey) }}</flux:select.option>
        @endforeach
    </flux:select>
</x-hata::admin.searchable-select>
