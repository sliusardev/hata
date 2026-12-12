{{--
    The rows of a resource's relationship Repeater, edited inside the parent's form (Hata\Forms\Components\Relationships\HasManyRepeater). Receives
    $field, $readOnly and $fieldLabel; the rows are the page's `children.<relation>`, not `$model`. Each row is a line
    of its sub-fields (drawn with their own partials at `children.<relation>.<index>.<sub>`, side by side on wide
    screens) with a drag handle and its actions; a drag is the Alpine sort bundled with Livewire, and every change is
    one of the page's actions (addChildRow, removeChildRow, moveChildRow), so the rows change only on the server.
--}}
@php
    $relation = $field->relation;
    $model = 'children.'.$relation;
    $rows = array_values(array_filter((array) data_get($this, $model), is_array(...)));
    $label = $fieldLabel ?? $field->labelText();
    $resourceForm = $this->form;
    $last = count($rows) - 1;
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="has-many-{{ $relation }}">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.repeater.count', ['count' => count($rows), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    @if ($rows !== [])
        <div
            class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700"
            @unless ($readOnly) x-sort="$wire.moveChildRow(@js($relation), $item, $position)" @endunless
            data-test="has-many-{{ $relation }}-rows"
        >
            @foreach ($rows as $index => $row)
                @php($rowKey = isset($row['id']) && is_scalar($row['id']) ? 'id-'.$row['id'] : 'new-'.$index)
                <div
                    wire:key="{{ $model }}-{{ $rowKey }}"
                    @unless ($readOnly) x-sort:item="{{ $index }}" @endunless
                    class="flex items-center gap-2 bg-white px-2 py-3 first:rounded-t-lg last:rounded-b-lg sm:px-3 dark:bg-zinc-900"
                    data-test="has-many-{{ $relation }}-row-{{ $index }}"
                >
                    @unless ($readOnly)
                        <button
                            type="button"
                            x-sort:handle
                            class="flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-zinc-400 hover:bg-zinc-100 hover:text-zinc-600 active:cursor-grabbing dark:hover:bg-white/10 dark:hover:text-zinc-200"
                            aria-label="{{ __('hata::content.form.menu.drag') }}"
                            title="{{ __('hata::content.form.menu.drag') }}"
                            data-test="has-many-{{ $relation }}-handle-{{ $index }}"
                        >
                            <svg class="size-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <circle cx="5.5" cy="3.5" r="1.25" /><circle cx="10.5" cy="3.5" r="1.25" />
                                <circle cx="5.5" cy="8" r="1.25" /><circle cx="10.5" cy="8" r="1.25" />
                                <circle cx="5.5" cy="12.5" r="1.25" /><circle cx="10.5" cy="12.5" r="1.25" />
                            </svg>
                        </button>
                    @endunless

                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="grid gap-3 md:auto-cols-fr md:grid-flow-col">
                            @foreach ($field->subFields as $subField)
                                <div class="min-w-0" wire:key="{{ $model }}-{{ $rowKey }}-{{ $subField->name }}" data-test="field-{{ $relation }}-{{ $index }}-{{ $subField->name }}">
                                    @include($subField->viewName(), [
                                        'field' => $subField,
                                        'model' => $model.'.'.$index.'.'.$subField->name,
                                        'readOnly' => $readOnly,
                                        'fieldLabel' => $resourceForm->rowLabelFor($field, $subField),
                                        'images' => [],
                                        'locale' => null,
                                    ])
                                </div>
                            @endforeach
                        </div>
                        <flux:error :name="$model.'.'.$index.'.id'" />
                    </div>

                    @unless ($readOnly)
                        <div class="flex shrink-0 items-center gap-0.5">
                            <flux:button size="sm" variant="ghost" icon="chevron-up" class="max-sm:hidden" :disabled="$index === 0" wire:click="moveChildRow('{{ $relation }}', {{ $index }}, {{ $index - 1 }})" :aria-label="__('hata::content.form.repeater.move_up')" :tooltip="__('hata::content.form.repeater.move_up')" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" class="max-sm:hidden" :disabled="$index === $last" wire:click="moveChildRow('{{ $relation }}', {{ $index }}, {{ $index + 1 }})" :aria-label="__('hata::content.form.repeater.move_down')" :tooltip="__('hata::content.form.repeater.move_down')" />
                            <flux:button size="sm" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!" wire:click="removeChildRow('{{ $relation }}', {{ $index }})" :aria-label="__('hata::content.form.repeater.remove')" :tooltip="__('hata::content.form.repeater.remove')" data-test="has-many-{{ $relation }}-remove-{{ $index }}" />
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>
    @else
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.repeater.empty') }}</flux:text>
        </div>
    @endif

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if (! $readOnly && count($rows) < $field->maxRows)
        <flux:button size="sm" icon="plus" wire:click="addChildRow('{{ $relation }}')" data-test="has-many-{{ $relation }}-add">{{ __('hata::content.form.repeater.add') }}</flux:button>
    @endif
</div>
