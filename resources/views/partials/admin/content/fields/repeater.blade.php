{{--
    A list of rows of sub-fields (a repeater). Receives $field, $model (the form property), $readOnly, and $images and
    $locale, passed on to the sub-fields. Each row is a card drawn with the sub-fields' own partials at
    `<model>.<index>.<sub-field>`, and `fieldKey` adds the row's key, so a row's pickers are made anew when rows move
    instead of keeping another row's place. Add, move and remove are the page's HasRepeaterRows actions.
--}}
@php
    $rows = array_values(array_filter((array) data_get($this, $model), is_array(...)));
    $label = $fieldLabel ?? $field->labelText();
    $last = count($rows) - 1;
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="repeater-{{ $field->name }}">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.repeater.count', ['count' => count($rows), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    @forelse ($rows as $index => $row)
        @php($rowKey = (string) ($row[Hata\Forms\Components\Repeater::ROW_KEY] ?? $index))
        <div wire:key="{{ $model }}-row-{{ $rowKey }}" class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700" data-test="repeater-{{ $field->name }}-row-{{ $index }}">
            <div class="flex items-center justify-between gap-2 border-b border-zinc-200 bg-zinc-50 py-1.5 ps-4 pe-1.5 dark:border-zinc-700 dark:bg-white/5">
                <flux:heading size="sm" class="tabular-nums">{{ __('hata::content.form.repeater.row', ['number' => $index + 1]) }}</flux:heading>
                @unless ($readOnly)
                    <div class="flex items-center gap-0.5">
                        <flux:button size="sm" variant="ghost" icon="chevron-up" :disabled="$index === 0" wire:click="moveRepeaterRow('{{ $field->name }}', {{ $index }}, -1)" :aria-label="__('hata::content.form.repeater.move_up')" :tooltip="__('hata::content.form.repeater.move_up')" />
                        <flux:button size="sm" variant="ghost" icon="chevron-down" :disabled="$index === $last" wire:click="moveRepeaterRow('{{ $field->name }}', {{ $index }}, 1)" :aria-label="__('hata::content.form.repeater.move_down')" :tooltip="__('hata::content.form.repeater.move_down')" />
                        <flux:button size="sm" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!" wire:click="removeRepeaterRow('{{ $field->name }}', {{ $index }})" :aria-label="__('hata::content.form.repeater.remove')" :tooltip="__('hata::content.form.repeater.remove')" data-test="repeater-{{ $field->name }}-remove-{{ $index }}" />
                    </div>
                @endunless
            </div>
            <div class="space-y-5 p-4">
                @foreach ($field->subFields as $subField)
                    <div wire:key="{{ $model }}-row-{{ $rowKey }}-{{ $subField->name }}" data-test="field-{{ $field->name }}-{{ $index }}-{{ $subField->name }}">
                        @include($subField->viewName(), [
                            'field' => $subField,
                            'model' => $model.'.'.$index.'.'.$subField->name,
                            'fieldKey' => $model.'.'.$index.'.'.$subField->name.'.'.$rowKey,
                            'fieldLabel' => null,
                            'readOnly' => $readOnly,
                            'images' => $images ?? [],
                            'locale' => $locale ?? null,
                        ])
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.repeater.empty') }}</flux:text>
        </div>
    @endforelse

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if (! $readOnly && count($rows) < $field->maxRows)
        <flux:button size="sm" icon="plus" wire:click="addRepeaterRow('{{ $field->name }}')" data-test="repeater-{{ $field->name }}-add">{{ __('hata::content.form.repeater.add') }}</flux:button>
    @endif
</div>
