{{--
    A multi-line text field. Receives $field, $model (the form property) and $readOnly; the hint is drawn below the input.
    A Textarea's recommendedLength() adds "N / <length>" under it, counted by Alpine from the field's state (no request).
--}}
@php($recommended = $field instanceof Hata\Forms\Components\Textarea ? $field->recommendedLength : null)
@if ($recommended !== null)
    <div x-data="{ get count() { return Array.from(String($wire.$get(@js($model)) ?? '')).length } }">
@endif
<flux:textarea wire:model="{{ $model }}" :label="$field->isLabelHidden ? null : ($fieldLabel ?? $field->labelText())" :aria-label="$field->isLabelHidden ? ($fieldLabel ?? $field->labelText()) : null" :description-trailing="$field->getHelperText()" :placeholder="(method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null)" :disabled="$readOnly" :rows="$field->rows ?? 3" resize="vertical" />
@if ($recommended !== null)
        <p class="mt-1 text-end text-xs tabular-nums text-zinc-500 dark:text-zinc-400" x-bind:class="count > {{ $recommended }} && 'text-amber-600! dark:text-amber-400!'" data-test="recommended-length">
            <span x-text="count">{{ mb_strlen((string) data_get($this, $model)) }}</span> / {{ $recommended }}
        </p>
    </div>
@endif
@include('hata::partials.admin.content.fields.bare-error')
