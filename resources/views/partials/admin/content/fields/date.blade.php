{{-- A date field (no time). Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input. --}}
<flux:input type="date" wire:model="{{ $model }}" :label="($fieldLabel ?? $field->labelText())" :description:trailing="$field->getHelperText()" :disabled="$readOnly" class="max-w-52" />
