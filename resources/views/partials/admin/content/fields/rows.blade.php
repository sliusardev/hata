{{--
    The items of a list of a form (Hata\Forms\Components\RowsField: a repeater's rows). Receives $field, $model (the
    form property), $readOnly, and $images and $locale, passed on to the sub-fields; $rowsPath, the list's path for the
    row actions (HasRows), is the field's name unless a parent list gives the path of its item's list.

    Each item is a card keyed by its key (`_key`): a header with the fold chevron, the item's header text
    (`itemHeader()`), up and down, and a "⋮" menu (Duplicate when `cloneable()`, Remove); its sub-fields are drawn with
    their own partials at `<model>.<data path>.<sub-field>`. A folded item draws only its header, so its body mounts no
    editor and no picker. Each sub-field's wrapper is keyed by the item's key and its index, so an item that changes
    place (a move, a removal or a duplicate above it) gets its inputs made anew, bound to the new index (a rich text
    editor reads its property once when it mounts), while an item that keeps its place keeps them; `fieldKey` does the
    same for the pickers. An item holding an error is marked in its header. A read-only form draws every item open,
    without actions.
--}}
@php
    $rowsPath ??= $field->name;
    $items = $field->items(data_get($this, $model));
    $label = $fieldLabel ?? $field->labelText();
    $last = count($items) - 1;
    $folds = $field->isCollapsible && ! $readOnly;
    $canAdd = ! $readOnly && count($items) < $field->maxRows;
    $kind = Illuminate\Support\Str::lower(class_basename($field));
    $test = $kind.'-'.$field->name;
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="{{ $test }}">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        <flux:text class="ms-auto text-xs tabular-nums">{{ __('hata::content.form.rows.count', ['count' => count($items), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    @forelse ($items as $index => $item)
        @php
            $rowKey = (string) ($item[Hata\Forms\Components\RowsField::ROW_KEY] ?? $index);
            $folded = $folds && isset($this->foldedRows[$rowKey]);
            $rowHasErrors = $errors->has($model.'.'.$index.'.*');
            $dataModel = $model.'.'.$field->dataPathOf($index);
            $bodyId = 'rows-'.Illuminate\Support\Str::slug(str_replace('.', '-', $model)).'-'.$rowKey;
        @endphp
        <div
            wire:key="{{ $model }}-row-{{ $rowKey }}"
            @class([
                'overflow-hidden rounded-lg border bg-white dark:bg-white/[2%]',
                'border-zinc-200 dark:border-zinc-700' => ! $rowHasErrors,
                'border-red-300 dark:border-red-400/50' => $rowHasErrors,
            ])
            data-test="{{ $test }}-row-{{ $index }}"
        >
            <div @class([
                'flex items-center gap-1 bg-zinc-50 py-1.5 pe-1.5 dark:bg-white/5',
                'ps-1.5' => $folds,
                'ps-4' => ! $folds,
                'border-b border-zinc-200 dark:border-zinc-700' => ! $folded,
            ])>
                @if ($folds)
                    <flux:button
                        size="sm"
                        variant="ghost"
                        :icon="$folded ? 'chevron-right' : 'chevron-down'"
                        wire:click="toggleRow('{{ $rowsPath }}', {{ $index }})"
                        aria-controls="{{ $bodyId }}"
                        aria-expanded="{{ $folded ? 'false' : 'true' }}"
                        :aria-label="$folded ? __('hata::content.form.rows.expand') : __('hata::content.form.rows.collapse')"
                        :tooltip="$folded ? __('hata::content.form.rows.expand') : __('hata::content.form.rows.collapse')"
                        data-test="{{ $test }}-toggle-{{ $index }}"
                    />
                @endif
                <flux:heading size="sm" class="min-w-0 flex-1 truncate tabular-nums">{{ $field->itemHeader($item, $index) }}</flux:heading>
                @if ($rowHasErrors)
                    <span class="flex shrink-0 items-center gap-1 px-1 text-xs font-medium text-red-600 dark:text-red-400" data-test="{{ $test }}-row-{{ $index }}-errors">
                        <flux:icon.exclamation-circle variant="micro" />
                        <span @class(['sr-only' => ! $folded])>{{ __('hata::content.form.rows.has_errors') }}</span>
                    </span>
                @endif
                @unless ($readOnly)
                    <div class="flex shrink-0 items-center gap-0.5">
                        <flux:button size="sm" variant="ghost" icon="chevron-up" :disabled="$index === 0" wire:click="moveRow('{{ $rowsPath }}', {{ $index }}, -1)" :aria-label="__('hata::content.form.rows.move_up')" :tooltip="__('hata::content.form.rows.move_up')" />
                        <flux:button size="sm" variant="ghost" icon="chevron-down" :disabled="$index === $last" wire:click="moveRow('{{ $rowsPath }}', {{ $index }}, 1)" :aria-label="__('hata::content.form.rows.move_down')" :tooltip="__('hata::content.form.rows.move_down')" />
                        <x-hata::admin.row-actions data-test="{{ $test }}-actions-{{ $index }}">
                            @if ($field->isCloneable && $canAdd)
                                <flux:menu.item icon="document-duplicate" wire:click="cloneRow('{{ $rowsPath }}', {{ $index }})" data-test="{{ $test }}-clone-{{ $index }}">{{ __('hata::content.form.rows.duplicate') }}</flux:menu.item>
                            @endif
                            <flux:menu.item icon="trash" variant="danger" wire:click="removeRow('{{ $rowsPath }}', {{ $index }})" data-test="{{ $test }}-remove-{{ $index }}">{{ __('hata::content.form.rows.remove') }}</flux:menu.item>
                        </x-hata::admin.row-actions>
                    </div>
                @endunless
            </div>
            @unless ($folded)
                <div id="{{ $bodyId }}" class="space-y-5 p-4">
                    @foreach ($field->fieldsOf($item) ?? [] as $subField)
                        <div wire:key="{{ $model }}-{{ $rowKey }}-{{ $index }}-{{ $subField->name }}" data-test="field-{{ $field->name }}-{{ $index }}-{{ $subField->name }}">
                            @include($subField->viewName(), [
                                'field' => $subField,
                                'model' => $dataModel.'.'.$subField->name,
                                'fieldKey' => $dataModel.'.'.$subField->name.'.'.$rowKey,
                                'fieldLabel' => null,
                                'rowsPath' => $rowsPath.'.'.$index.'.'.$subField->name,
                                'readOnly' => $readOnly,
                                'images' => $images ?? [],
                                'locale' => $locale ?? null,
                            ])
                        </div>
                    @endforeach
                </div>
            @endunless
        </div>
    @empty
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.rows.empty') }}</flux:text>
        </div>
    @endforelse

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if ($canAdd)
        <flux:button size="sm" icon="plus" wire:click="addRow('{{ $rowsPath }}')" data-test="{{ $test }}-add">{{ __('hata::content.form.rows.add') }}</flux:button>
    @endif
</div>
