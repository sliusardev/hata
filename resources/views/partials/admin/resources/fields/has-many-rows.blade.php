{{--
    The rows of a resource's relationship Repeater, edited inside the parent's form (Hata\Forms\Components\Relationships\HasManyRepeater). Receives
    $field, $readOnly and $fieldLabel; the rows are the page's `children.<relation>`, not `$model`. Each row is a line
    of its sub-fields (drawn with their own partials at `children.<relation>.<index>.<sub>`, side by side when the
    row is wide enough, stacked otherwise) with a drag handle and its actions; a drag is the shared one (`sortableRows`, levels off; the copy that
    follows the pointer names the row by its first field's value), and every change is one of the field's actions in
    the runner's `field` placement (`add`, `delete`, `reorder` for a drop and for up and down, each with the row's
    index as `item`), so the rows change only on the server. Add and Remove are drawn by the shared action button
    (`<x-hata::actions.button>`: label, icon, colour, tooltip, disabled); a disabled reorder draws its arrows disabled
    and no drag.
    Rows that every translation shares (`sharedByTranslations()`) say so under them on a site with several languages.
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
    // the field's row actions as the runner gives them (`ResourceFormPage::fieldBuiltIns()`)
    $rowsContext = ['placement' => 'field', 'form' => Hata\Forms\Form::STATE_PATH, 'path' => $field->name];
    $rowActions = collect($this->visibleActionsIn('field', $rowsContext))->keyBy(fn ($rowAction) => $rowAction->getName());
    $rowCall = fn (string $name, array $arguments = []): string => 'mountAction('.Illuminate\Support\Js::from($name).', '.Illuminate\Support\Js::from((object) $arguments).', '.Illuminate\Support\Js::from($rowsContext).')';
    $reorders = ! $readOnly && $rowActions->has('reorder') && count($rows) > 1;
    // a disabled reorder draws its arrows disabled, and the rows do not drag
    $reorderOff = $reorders && $rowActions['reorder']->isDisabled();
    $drags = $reorders && ! $reorderOff;
    $removes = ! $readOnly && $rowActions->has('delete');
    // the sub-fields sit side by side as many to a line as the row's own width gives about 11rem each, stacked on a
    // phone (a container query, so a narrow main column counts, not the screen); a count that would leave one field
    // alone on a line is passed over; the classes are literal for Tailwind's scan
    $columns = match (min(count(array_filter($field->subFields, fn ($subField) => ! $field->takesOwnLine($subField))), 7)) {
        0,
        1 => '',
        2 => '@[22rem]:grid-cols-2',
        3 => '@[33rem]:grid-cols-3',
        4 => '@[22rem]:grid-cols-2 @[44rem]:grid-cols-4',
        5 => '@[22rem]:grid-cols-2 @[33rem]:grid-cols-3 @[55rem]:grid-cols-5',
        6 => '@[22rem]:grid-cols-2 @[33rem]:grid-cols-3 @[66rem]:grid-cols-6',
        default => '@[22rem]:grid-cols-2 @[33rem]:grid-cols-3 @[44rem]:grid-cols-4',
    };
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="has-many-{{ $relation }}">
    <div class="flex items-center justify-between gap-3">
        @unless ($field->isLabelHidden)
            <flux:label>{{ $label }}</flux:label>
        @endunless
        @if (($hintActions ?? []) !== [])
            <div class="ms-auto flex items-center gap-3" data-test="rows-hint-actions">
                @foreach ($hintActions as $hintAction)
                    <x-hata::actions.button :action="$hintAction" :context="$fieldActionContext" size="xs" data-test="field-action-{{ $hintAction->getName() }}" />
                @endforeach
            </div>
        @endif
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.rows.count', ['count' => count($rows), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    @if ($rows !== [])
        <div wire:key="{{ $model }}-rows-{{ $drags ? 'sortable' : 'still' }}" @if ($drags) x-data="sortableRows({ mount: 'reorder', context: @js($rowsContext) })" @endif>
        @if ($drags)
            @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => false, 'tag' => 'div'])
        @endif
        <div
            class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700"
            @if ($drags) x-ref="list" @endif
            data-test="has-many-{{ $relation }}-rows"
        >
            @foreach ($rows as $index => $row)
                @php($rowKey = isset($row['id']) && is_scalar($row['id']) ? 'id-'.$row['id'] : 'new-'.$index)
                <div
                    wire:key="{{ $model }}-{{ $rowKey }}"
                    @if ($drags) data-sort-row @endif
                    class="flex items-center gap-2 bg-white px-2 py-3 first:rounded-t-lg last:rounded-b-lg data-[dragging]:hidden sm:px-3 dark:bg-zinc-900"
                    data-test="has-many-{{ $relation }}-row-{{ $index }}"
                >
                    @if ($drags)
                        @include('hata::partials.admin.sortable.handle', ['test' => 'has-many-'.$relation.'-handle-'.$index, 'handleLabel' => null])
                    @endif

                    <div class="@container min-w-0 flex-1 space-y-2">
                        <div class="grid gap-3 {{ $columns }}">
                            @foreach ($field->subFields as $subField)
                                <div @class(['min-w-0', 'col-span-full' => $field->takesOwnLine($subField)]) wire:key="{{ $model }}-{{ $rowKey }}-{{ $index }}-{{ $subField->name }}" data-test="field-{{ $relation }}-{{ $index }}-{{ $subField->name }}">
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

                    @if ($reorders || $removes)
                        <div class="flex shrink-0 items-center gap-0.5">
                            @if ($reorders)
                            <flux:button size="sm" variant="ghost" icon="chevron-up" class="max-sm:hidden" :disabled="$reorderOff || $index === 0" wire:click="{{ $reorderOff ? '' : $rowCall('reorder', ['item' => $index, 'position' => $index - 1]) }}" :aria-label="__('hata::content.form.rows.move_up')" :tooltip="$rowActions['reorder']->getTooltip() ?? __('hata::content.form.rows.move_up')" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" class="max-sm:hidden" :disabled="$reorderOff || $index === $last" wire:click="{{ $reorderOff ? '' : $rowCall('reorder', ['item' => $index, 'position' => $index + 1]) }}" :aria-label="__('hata::content.form.rows.move_down')" :tooltip="$rowActions['reorder']->getTooltip() ?? __('hata::content.form.rows.move_down')" />
                            @endif
                            @if ($removes)
                            <x-hata::actions.button :action="$rowActions['delete']" :context="$rowsContext" :arguments="['item' => $index]" as="iconButton" data-test="has-many-{{ $relation }}-remove-{{ $index }}" />
                            @endif
                        </div>
                    @endif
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

    @if ($field->isSharedByTranslations && count(app(Hata\Support\Localization\ContentLocales::class)->activeCodes()) > 1)
        <flux:text class="text-xs" data-test="has-many-{{ $relation }}-shared">{{ __('hata::content.form.rows.shared') }}</flux:text>
    @endif

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if (! $readOnly && $rowActions->has('add') && count($rows) < $field->maxRows)
        <x-hata::actions.button :action="$rowActions['add']" :context="$rowsContext" data-test="has-many-{{ $relation }}-add" />
    @endif
</div>
