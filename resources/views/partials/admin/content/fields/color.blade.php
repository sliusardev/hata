{{--
    A colour field (#rrggbb). Receives $field, $model (the form property) and $readOnly. The browser's colour picker and
    the hex value beside it hold the same property, so either one changes the other at once. The picker is bound
    through Alpine rather than wire:model: a native colour input takes only #rrggbb, so while the value is empty or not
    a colour yet it holds white under an empty swatch (a struck-through square) instead of the browser's black and its
    console warning. The error is drawn once, by the field, and the hex input is marked invalid with it.
--}}
@php
    $value = isset($this) ? data_get($this, $model) : null;
    $isColor = is_string($value) && preg_match(Hata\Forms\Components\ColorPicker::PATTERN, trim($value)) === 1;
@endphp
<flux:field>
    <flux:label>{{ ($fieldLabel ?? $field->labelText()) }}</flux:label>
    <div class="flex items-center gap-2">
        <div
            class="relative h-10 w-14 shrink-0"
            x-data="{
                get hex() {
                    const value = $wire.$get(@js($model));

                    return typeof value === 'string' && /^#[0-9a-fA-F]{6}$/.test(value.trim()) ? value.trim().toLowerCase() : null;
                },
            }"
        >
            <input
                type="color"
                value="{{ $isColor ? strtolower(trim($value)) : '#ffffff' }}"
                x-bind:value="hex ?? '#ffffff'"
                @unless ($readOnly) x-on:input="$wire.$set(@js($model), $event.target.value, false)" @endunless
                aria-label="{{ __('hata::content.form.color_pick', ['label' => ($fieldLabel ?? $field->labelText())]) }}"
                @disabled($readOnly)
                class="block size-full cursor-pointer rounded-lg border border-zinc-200 bg-white p-1 disabled:cursor-not-allowed disabled:bg-zinc-50 disabled:opacity-60 dark:border-zinc-600 dark:bg-zinc-700 dark:disabled:border-white/5 dark:disabled:bg-white/[3%]"
            />
            <span
                x-show="hex === null"
                @if ($isColor) style="display: none" @endif
                aria-hidden="true"
                class="pointer-events-none absolute inset-1.5 rounded-sm border border-zinc-300 bg-white bg-[linear-gradient(to_top_right,transparent_calc(50%-0.75px),var(--color-zinc-400)_50%,transparent_calc(50%+0.75px))] dark:border-zinc-500 dark:bg-zinc-700"
                data-test="color-empty"
            ></span>
        </div>
        <flux:input wire:model="{{ $model }}" :disabled="$readOnly" placeholder="#2563eb" maxlength="7" class="max-w-48 font-mono" />
    </div>
    <flux:error :name="$model" />
    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
</flux:field>
