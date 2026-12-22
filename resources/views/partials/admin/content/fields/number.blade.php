{{-- A number field. Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input; $suffixActions inside it, at its end. --}}
@if (($suffixActions ?? []) !== [])
<flux:input type="number" step="any" inputmode="decimal" wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" class="max-w-48">
    <x-slot name="iconTrailing">
        <div class="-me-1 flex items-center gap-0.5" data-test="field-suffix-actions">
            @foreach ($suffixActions as $suffixAction)
                <x-hata::actions.button :action="$suffixAction" :context="$fieldActionContext" size="sm" data-test="field-action-{{ $suffixAction->getName() }}" />
            @endforeach
        </div>
    </x-slot>
</flux:input>
@else
<flux:input type="number" step="any" inputmode="decimal" wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" class="max-w-48" />
@endif
@include('hata::partials.admin.content.fields.bare-error')
