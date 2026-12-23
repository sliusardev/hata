{{--
    A choice of fixed options as radio buttons (Hata\Forms\Components\Radio). Receives $field, $model (the form property)
    and $readOnly; optional $fieldLabel and $optionLabel (a closure translating an option's label or description, for a
    theme's settings), $record and $context. Native radio inputs sharing one name: the arrow keys move between them
    and Tab leaves the group. Stacked, in a row (inline()) or as cards (cards(), in the grid of columns()) with the
    option's drawing (optionPreview()), swatches, label and description, the chosen card ringed in the accent colour. The options
    disableOptionWhen() names are drawn disabled; the hint is drawn under the label, the error once under the options.
--}}
@php
    $radioId = 'radio-'.str_replace(['.', '_'], '-', $model);
    $radioLabel = $fieldLabel ?? $field->labelText();
    $radioCurrent = isset($this) ? data_get($this, $model) : null;
    $radioCurrent = is_scalar($radioCurrent) ? (string) $radioCurrent : null;
    $radioDisabled = $field->disabledValues($record ?? null, $context ?? null);
    $radioText = fn (string $key): string => isset($optionLabel) ? $optionLabel($key) : __($key);
@endphp
<div class="space-y-3" role="radiogroup" @if ($field->isLabelHidden) aria-label="{{ $radioLabel }}" @else aria-labelledby="{{ $radioId }}-label" @endif data-test="radio-{{ $field->name }}">
    @unless ($field->isLabelHidden)
        <div>
            <flux:label id="{{ $radioId }}-label">{{ $radioLabel }}</flux:label>
            @if ($field->getHelperText() !== null)
                <flux:description class="mt-1">{{ $field->getHelperText() }}</flux:description>
            @endif
        </div>
    @endunless

    <div class="{{ $field->optionsClasses() }}">
        @foreach ($field->options as $value => $optionKey)
            @php
                $optionDisabled = $readOnly || in_array((string) $value, $radioDisabled, true);
                $optionDescription = $field->descriptionOf($value);
                $optionSwatches = $field->swatchesOf($value);
            @endphp
            <label
                wire:key="{{ $model }}-{{ $value }}"
                data-test="radio-option-{{ $field->name }}-{{ $value }}"
                @class([
                    'group/radio relative flex gap-3',
                    'cursor-pointer' => ! $optionDisabled,
                    'cursor-not-allowed opacity-60' => $optionDisabled,
                    'flex-col rounded-lg border border-zinc-200 p-3 transition hover:border-zinc-300 has-checked:border-accent has-checked:ring-2 has-checked:ring-accent has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent dark:border-zinc-700 dark:hover:border-zinc-600 dark:has-checked:border-accent' => $field->asCards,
                    'items-start' => ! $field->asCards,
                ])
            >
                <input
                    type="radio"
                    name="{{ $model }}"
                    value="{{ $value }}"
                    wire:model="{{ $model }}"
                    @checked($radioCurrent === (string) $value)
                    @disabled($optionDisabled)
                    @class(['sr-only' => $field->asCards, 'mt-0.5 size-4 shrink-0 accent-accent' => ! $field->asCards])
                />
                @if ($field->asCards && $field->optionPreview !== null)
                    @include($field->optionPreview, ['value' => (string) $value])
                @endif
                @if ($optionSwatches !== [])
                    <span class="flex items-center gap-1" aria-hidden="true">
                        @foreach ($optionSwatches as $swatch)
                            <span class="size-5 rounded-full border border-black/10 dark:border-white/10" style="background: {{ $swatch }}"></span>
                        @endforeach
                    </span>
                @endif
                <span class="min-w-0">
                    <span class="block text-sm font-medium text-zinc-800 dark:text-white">{{ $radioText($optionKey) }}</span>
                    @if ($optionDescription !== null)
                        <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $radioText($optionDescription) }}</span>
                    @endif
                </span>
            </label>
        @endforeach
    </div>

    @if ($field->isLabelHidden && $field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
    <flux:error :name="$model" />
</div>
