{{--
    One file from the media library. Receives $field, $model (the form property) and $readOnly. The picker shows the
    chosen file; a read-only form shows it without the buttons (see entry-form's read-only media list).
--}}
@if ($readOnly)
    @include('hata::partials.admin.content.fields.read-only-media', ['label' => ($fieldLabel ?? $field->labelText()), 'ids' => $field->mediaIds(data_get($this, $model))])
@else
    <livewire:hata::media-picker wire:model="{{ $model }}" :accept="$field->accept" :label="($fieldLabel ?? $field->labelText())" :key="'field-picker-'.$model" />
    <flux:error :name="$model" />
@endif
