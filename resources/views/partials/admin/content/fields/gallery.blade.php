{{--
    Several images from the media library, in the order they were picked. Receives $field, $model and $readOnly.
    Optional $fieldKey: the picker's key when the model path alone does not name the input (a repeater's row).
--}}
@if ($readOnly)
    @include('hata::partials.admin.content.fields.read-only-media', ['label' => ($fieldLabel ?? $field->labelText()), 'hideLabel' => $field->isLabelHidden, 'ids' => $field->mediaIds(data_get($this, $model))])
@else
    <livewire:hata::media-picker wire:model="{{ $model }}" accept="image" multiple :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :key="'field-picker-'.($fieldKey ?? $model)" />
    <flux:error :name="$model" />
@endif
@if ($field->getHelperText() !== null)
    <flux:description class="mt-2">{{ $field->getHelperText() }}</flux:description>
@endif
