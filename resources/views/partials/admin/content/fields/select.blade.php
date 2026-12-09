{{--
    A choice of fixed options of a content type. Receives $field, $model (the form property) and $readOnly. Option
    labels may be translation keys; the empty choice is the field's placeholder, else "None"; the hint is drawn below. Optional: $fieldLabel (the label as shown) and $optionLabel (a closure
    translating an option's label), for a form whose labels are not the site's translations (a theme's settings).
--}}
<flux:select wire:model="{{ $model }}" :label="($fieldLabel ?? $field->labelText())" :description:trailing="$field->getHelperText()" :disabled="$readOnly" class="max-w-xs">
    <flux:select.option value="">{{ (method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null) ?? __('hata::content.form.select_none') }}</flux:select.option>
    @foreach ($field->options as $value => $optionKey)
        <flux:select.option :value="$value" wire:key="{{ $model }}-{{ $value }}">{{ isset($optionLabel) ? $optionLabel($optionKey) : __($optionKey) }}</flux:select.option>
    @endforeach
</flux:select>
