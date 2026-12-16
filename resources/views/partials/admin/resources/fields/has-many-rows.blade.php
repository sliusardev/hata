{{--
    The rows of a resource's relationship Repeater, edited inside the parent's form (Hata\Forms\Components\Relationships\HasManyRepeater). Receives
    $field, $readOnly and $fieldLabel; the rows are the page's `children.<relation>`, not `$model`. Each row is a line
    of its sub-fields (drawn with their own partials at `children.<relation>.<index>.<sub>`, side by side when the
    row is wide enough, stacked otherwise) with a drag handle and its actions; a drag is the shared one (`sortableRows`, levels off; the copy that
    follows the pointer names the row by its first field's value), and every change is one of the page's actions
    (addChildRow, removeChildRow, moveChildRow for a drop and for up and down), so the rows change only on the server.
    A field that is not `reorderable()`, or holds a single row, draws neither the handle nor up and down and loads no
    drag; the list is keyed by whether it reorders, so the second row added makes it anew, draggable. A new row has no
    id, so a drop sends its index, and the next drag waits for the drop's answer (`sortSent()`).
--}}
@php
    $relation = $field->relation;
    $model = 'children.'.$relation;
    $rows = array_values(array_filter((array) data_get($this, $model), is_array(...)));
    $label = $fieldLabel ?? $field->labelText();
    $resourceForm = $this->form;
    $last = count($rows) - 1;
    $reorders = ! $readOnly && $field->isReorderable && count($rows) > 1;
    // the sub-fields sit side by side once the row's own width gives each about 11rem, stacked below that (a container
    // query, so a narrow main column stacks them as a phone does); the classes are literal for Tailwind's scan
    $columns = match (min(count($field->subFields), 5)) {
        1 => '',
        2 => '@[22rem]:grid-flow-col @[22rem]:auto-cols-fr',
        3 => '@[33rem]:grid-flow-col @[33rem]:auto-cols-fr',
        4 => '@[44rem]:grid-flow-col @[44rem]:auto-cols-fr',
        default => '@[55rem]:grid-flow-col @[55rem]:auto-cols-fr',
    };
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="has-many-{{ $relation }}">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.rows.count', ['count' => count($rows), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    @if ($rows !== [])
        <div wire:key="{{ $model }}-rows-{{ $reorders ? 'sortable' : 'still' }}" @if ($reorders) x-data="sortableRows({ action: 'moveChildRow', args: [@js($relation)] })" @endif>
        @if ($reorders)
            @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => false, 'tag' => 'div'])
        @endif
        <div
            class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700"
            @if ($reorders) x-ref="list" @endif
            data-test="has-many-{{ $relation }}-rows"
        >
            @foreach ($rows as $index => $row)
                @php($rowKey = isset($row['id']) && is_scalar($row['id']) ? 'id-'.$row['id'] : 'new-'.$index)
                <div
                    wire:key="{{ $model }}-{{ $rowKey }}"
                    @if ($reorders) data-sort-row @endif
                    class="flex items-center gap-2 bg-white px-2 py-3 first:rounded-t-lg last:rounded-b-lg data-[dragging]:hidden sm:px-3 dark:bg-zinc-900"
                    data-test="has-many-{{ $relation }}-row-{{ $index }}"
                >
                    @if ($reorders)
                        @include('hata::partials.admin.sortable.handle', ['test' => 'has-many-'.$relation.'-handle-'.$index, 'handleLabel' => null])
                    @endif

                    <div class="@container min-w-0 flex-1 space-y-2">
                        <div class="grid gap-3 {{ $columns }}">
                            @foreach ($field->subFields as $subField)
                                <div class="min-w-0" wire:key="{{ $model }}-{{ $rowKey }}-{{ $index }}-{{ $subField->name }}" data-test="field-{{ $relation }}-{{ $index }}-{{ $subField->name }}">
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
                            @if ($reorders)
                            <flux:button size="sm" variant="ghost" icon="chevron-up" class="max-sm:hidden" :disabled="$index === 0" wire:click="moveChildRow('{{ $relation }}', {{ $index }}, {{ $index - 1 }})" :aria-label="__('hata::content.form.rows.move_up')" :tooltip="__('hata::content.form.rows.move_up')" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" class="max-sm:hidden" :disabled="$index === $last" wire:click="moveChildRow('{{ $relation }}', {{ $index }}, {{ $index + 1 }})" :aria-label="__('hata::content.form.rows.move_down')" :tooltip="__('hata::content.form.rows.move_down')" />
                            @endif
                            <flux:button size="sm" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!" wire:click="removeChildRow('{{ $relation }}', {{ $index }})" :aria-label="__('hata::content.form.rows.remove')" :tooltip="__('hata::content.form.rows.remove')" data-test="has-many-{{ $relation }}-remove-{{ $index }}" />
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>
        </div>
    @else
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.rows.empty') }}</flux:text>
        </div>
    @endif

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if (! $readOnly && count($rows) < $field->maxRows)
        <flux:button size="sm" icon="plus" wire:click="addChildRow('{{ $relation }}')" data-test="has-many-{{ $relation }}-add">{{ __('hata::content.form.rows.add') }}</flux:button>
    @endif
</div>
