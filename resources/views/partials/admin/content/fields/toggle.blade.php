{{-- A yes/no field. Receives $field, $model (the form property) and $readOnly; the hint is drawn under the switch's label. --}}
<flux:switch wire:model="{{ $model }}" :label="($fieldLabel ?? $field->labelText())" :description="$field->getHelperText()" :disabled="$readOnly" align="left" />
