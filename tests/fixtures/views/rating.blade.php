<flux:field data-test="rating-field">
    <flux:label>{{ $fieldLabel }}</flux:label>
    <flux:input type="number" min="1" max="5" wire:model="{{ $model }}" :disabled="$readOnly" />
    <flux:error :name="$model" />
</flux:field>
