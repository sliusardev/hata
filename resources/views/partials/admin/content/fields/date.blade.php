{{-- A date field (no time). Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input. --}}
<flux:input type="date" wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :disabled="$readOnly" class="max-w-52" />
@include('hata::partials.admin.content.fields.bare-error')
