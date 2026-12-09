{{--
    A colour field (#rrggbb). Receives $field, $model (the form property) and $readOnly. The browser's colour picker and
    the hex value beside it are bound to the same property, so either one changes the other at once.
--}}
<flux:field>
    <flux:label>{{ ($fieldLabel ?? $field->labelText()) }}</flux:label>
    <div class="flex items-center gap-2">
        <input
            type="color"
            wire:model="{{ $model }}"
            aria-label="{{ __('hata::content.form.color_pick', ['label' => ($fieldLabel ?? $field->labelText())]) }}"
            @disabled($readOnly)
            class="h-10 w-14 shrink-0 cursor-pointer rounded-lg border border-zinc-200 bg-white p-1 disabled:cursor-default disabled:opacity-75 dark:border-zinc-600 dark:bg-zinc-700"
        />
        <flux:input wire:model="{{ $model }}" :disabled="$readOnly" placeholder="#2563eb" maxlength="7" class="max-w-48 font-mono" />
    </div>
    <flux:error :name="$model" />
    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif
</flux:field>
