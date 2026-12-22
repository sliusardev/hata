{{-- A yes/no field. Receives $field, $model (the form property) and $readOnly; the hint is drawn under the switch's label. --}}
<flux:switch wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description="$field->getHelperText()" :disabled="$readOnly" align="left" />
@include('hata::partials.admin.content.fields.bare-error')
