{{-- Several images from the media library, in the order they were picked. Receives $field, $model and $readOnly. --}}
@if ($readOnly)
    @include('hata::partials.admin.content.fields.read-only-media', ['label' => ($fieldLabel ?? $field->labelText()), 'ids' => $field->mediaIds(data_get($this, $model))])
@else
    <livewire:hata::media-picker wire:model="{{ $model }}" accept="image" multiple :label="($fieldLabel ?? $field->labelText())" :key="'field-picker-'.$model" />
    <flux:error :name="$model" />
@endif
