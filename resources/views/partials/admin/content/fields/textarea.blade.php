{{-- A multi-line text field of a content type. Receives $field, $model (the form property) and $readOnly. --}}
<flux:textarea wire:model="{{ $model }}" :label="($fieldLabel ?? $field->labelText())" :description="$field->helpText()" :disabled="$readOnly" rows="3" resize="vertical" />
