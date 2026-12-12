{{--
    One file from the media library. Receives $field, $model (the form property) and $readOnly. The picker shows the
    chosen file; a read-only form shows it without the buttons (see entry-form's read-only media list). Optional
    $fieldKey: the picker's key when the model path alone does not name the input (a repeater's row).
--}}
@if ($readOnly)
    @include('hata::partials.admin.content.fields.read-only-media', ['label' => ($fieldLabel ?? $field->labelText()), 'hideLabel' => $field->isLabelHidden, 'ids' => $field->mediaIds(data_get($this, $model))])
@else
    <livewire:hata::media-picker wire:model="{{ $model }}" :accept="$field->accept" :extensions="$field->extensions ?? null" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :key="'field-picker-'.($fieldKey ?? $model)" />
    <flux:error :name="$model" />
@endif
@if ($field->getHelperText() !== null)
    <flux:description class="mt-2">{{ $field->getHelperText() }}</flux:description>
@endif
