{{--
    A number on a range input (Hata\Forms\Components\Slider). Receives $field, $model (the form property) and $readOnly.
    The value beside the label follows the thumb in the browser (Alpine reads the input), with no request; the words
    of rangeLabels() sit under the ends.
--}}
@php
    $sliderValue = isset($this) ? data_get($this, $model) : null;
    $sliderValue = is_numeric($sliderValue) ? $sliderValue + 0 : $field->minValue;
    $sliderId = 'slider-'.str_replace('.', '-', $model);
    $sliderLabel = $fieldLabel ?? $field->labelText();
@endphp
<flux:field x-data="{ current: @js($sliderValue) }">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label for="{{ $sliderId }}">{{ $sliderLabel }}</flux:label>
        @endunless
        <span class="ms-auto text-sm font-medium tabular-nums text-zinc-800 dark:text-white" x-text="current" data-test="slider-value-{{ $field->name }}">{{ $sliderValue }}</span>
    </div>
    <input
        id="{{ $sliderId }}"
        type="range"
        min="{{ $field->minValue }}"
        max="{{ $field->maxValue }}"
        step="{{ $field->step }}"
        wire:model="{{ $model }}"
        x-on:input="current = $event.target.value"
        @if ($field->isLabelHidden) aria-label="{{ $sliderLabel }}" @endif
        @disabled($readOnly)
        class="w-full accent-accent disabled:cursor-not-allowed disabled:opacity-60"
    />
    @if ($field->minLabel() !== null || $field->maxLabel() !== null)
        <div class="flex justify-between gap-3 text-xs text-zinc-500 dark:text-zinc-400">
            <span>{{ $field->minLabel() }}</span>
            <span>{{ $field->maxLabel() }}</span>
        </div>
    @endif
    <flux:error :name="$model" />
    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
</flux:field>
