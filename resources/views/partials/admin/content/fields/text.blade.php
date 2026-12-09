{{-- A one-line text field of a content type. Receives $field, $model (the form property) and $readOnly. --}}
<flux:input wire:model="{{ $model }}" :type="match ($field->format ?? null) { 'email' => 'email', 'url' => 'url', default => 'text' }" :label="($fieldLabel ?? $field->labelText())" :description="$field->getHelperText()" :disabled="$readOnly" maxlength="255" />
