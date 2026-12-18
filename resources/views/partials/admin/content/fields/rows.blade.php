{{--
    The items of a list of a form (Hata\Forms\Components\RowsField: a repeater's rows, a builder's blocks). Receives
    $field, $model (the form property), $readOnly, and $images and $locale, passed on to the sub-fields; $rowsPath, the
    list's path for the row actions (HasRows: the list field's actions in the runner's `field` placement, `add`,
    `delete`, `clone`, `reorder`, `collapse`, each drawn only when the runner shows it, with its label and icon), is
    the field's name unless a parent list gives the path of its item's list; $labelKey, the list's label key in its form (`Form::labelKeyFor()`), under which the items' fields are
    named (`RowsField::subFieldLabel()`); $nestedRows, true for a list inside an item, drawn one level lighter.

    Each item is a card keyed by its key (`_key`): a header with the drag handle, the fold chevron, a block's icon, the
    item's header text (`itemHeader()`), up and down, and a "⋮" menu (Duplicate when `cloneable()`, Remove); its sub-fields are drawn
    with their own partials at `<model>.<data path>.<sub-field>`. A folded item draws only its header, so its body
    mounts no editor and no picker. Each sub-field's wrapper is keyed by the item's key and its index, so an item that
    changes place (a move, a removal or a duplicate above it) gets its inputs made anew, bound to the new index (a rich
    text editor reads its property once when it mounts), while an item that keeps its place keeps them; `fieldKey`
    does the same for the pickers. An item holding an error is marked in its header. A block whose kind the builder no
    longer declares is a muted card with only up, down and Remove. A builder adds a block through a picker of its
    kinds, a kind at its `maxItems()` disabled. A read-only form folds and unfolds its items as an editable one does
    (the same items start folded), without the other actions. A drag by the handle (`sortableRows`, levels off; the
    copy that follows the pointer shows the item's header, never its editors) mounts `reorder` with the item's key
    (`data-id`, so a drop counted against a list that changed since moves the item it named) and its place after, as
    up and down do; a list that is not `reorderable()`, or holds a single item, has neither, and loads no drag.
    The list is keyed by whether it reorders, so the second item added makes it anew, draggable.
--}}
@php
    $rowsPath ??= $field->name;
    $labelKey ??= null;
    $nestedRows ??= false;
    $builder = $field instanceof Hata\Forms\Components\Builder ? $field : null;
    $texts = $builder === null ? 'rows' : 'builder';
    $items = $field->items(data_get($this, $model));
    $label = $fieldLabel ?? $field->labelText();
    $last = count($items) - 1;
    // the list's row actions as the runner gives them (the field's built-ins, changed by its `addAction()` …)
    $rowsContext = ['placement' => 'field', 'form' => Hata\Forms\Form::STATE_PATH, 'path' => $rowsPath];
    $rowActions = collect($this->visibleActionsIn('field', $rowsContext))->keyBy(fn ($rowAction) => $rowAction->getName());
    $rowCall = fn (string $name, array $arguments = []): string => 'mountAction('.Illuminate\Support\Js::from($name).', '.Illuminate\Support\Js::from((object) $arguments).', '.Illuminate\Support\Js::from($rowsContext).')';
    $folds = $field->isCollapsible && $rowActions->has('collapse');
    $canAdd = ! $readOnly && $rowActions->has('add') && count($items) < $field->maxRows;
    $reorders = ! $readOnly && $rowActions->has('reorder') && count($items) > 1;
    $removes = ! $readOnly && $rowActions->has('delete');
    $kind = Illuminate\Support\Str::lower(class_basename($field));
    $test = $kind.'-'.$field->name;
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="{{ $test }}">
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
        <flux:text @class(['text-xs tabular-nums', 'ms-auto' => ($hintActions ?? []) === []])>{{ __('hata::content.form.rows.count', ['count' => count($items), 'max' => $field->maxRows]) }}</flux:text>
    </div>

    <div
        class="space-y-3"
        wire:key="{{ $model }}-rows-{{ $reorders ? 'sortable' : 'still' }}"
        @if ($reorders) x-data="sortableRows({ mount: 'reorder', context: @js($rowsContext), byId: true })" @endif
        @if ($reorders) x-ref="list" @endif
    >
    @if ($reorders)
        @include('hata::partials.admin.sortable.templates', ['leads' => false, 'count' => false, 'tag' => 'div'])
    @endif
    @forelse ($items as $index => $item)
        @php
            $rowKey = (string) ($item[Hata\Forms\Components\RowsField::ROW_KEY] ?? $index);
            $block = $builder?->block((string) $item['type']);
            $unknown = $builder !== null && $block === null;
            $folded = $folds && ! $unknown && isset($this->foldedRows[$rowKey]);
            $rowHasErrors = $errors->has($model.'.'.$index.'.*');
            $dataModel = $model.'.'.$field->dataPathOf($index);
            $bodyId = 'rows-'.Illuminate\Support\Str::slug(str_replace('.', '-', $model)).'-'.$rowKey;
        @endphp
        <div
            wire:key="{{ $model }}-row-{{ $rowKey }}"
            @if ($reorders) data-sort-row data-id="{{ $rowKey }}" @endif
            @class([
                'overflow-hidden border data-[dragging]:hidden',
                'rounded-lg bg-white dark:bg-white/[2%]' => ! $nestedRows && ! $unknown,
                'rounded-md bg-white/70 dark:bg-white/[1%]' => $nestedRows,
                'rounded-lg border-dashed bg-zinc-50/70 dark:bg-white/[1%]' => $unknown,
                'border-zinc-200 dark:border-zinc-700' => ! $rowHasErrors && ! $nestedRows,
                'border-zinc-200/80 dark:border-zinc-700/70' => ! $rowHasErrors && $nestedRows,
                'border-red-300 dark:border-red-400/50' => $rowHasErrors,
            ])
            data-test="{{ $test }}-row-{{ $index }}"
        >
            <div @class([
                'flex items-center gap-1 py-1.5 pe-1.5',
                'bg-zinc-50 dark:bg-white/5' => ! $nestedRows && ! $unknown,
                'bg-zinc-50/50 dark:bg-white/[3%]' => $nestedRows,
                'ps-1' => $reorders,
                'ps-1.5' => ! $reorders && $folds && ! $unknown,
                'ps-4' => ! $reorders && (! $folds || $unknown),
                'border-b border-zinc-200 dark:border-zinc-700' => ! $folded && ! $unknown && ! $nestedRows,
                'border-b border-zinc-200/80 dark:border-zinc-700/70' => ! $folded && $nestedRows,
            ])>
                @if ($reorders)
                    @include('hata::partials.admin.sortable.handle', ['test' => $test.'-handle-'.$index, 'handleLabel' => null])
                @endif
                @if ($folds && ! $unknown)
                    <flux:button
                        size="sm"
                        variant="ghost"
                        :icon="$folded ? 'chevron-right' : 'chevron-down'"
                        wire:click="{{ $rowCall('collapse', ['item' => $rowKey]) }}"
                        aria-controls="{{ $bodyId }}"
                        aria-expanded="{{ $folded ? 'false' : 'true' }}"
                        :aria-label="$folded ? __('hata::content.form.rows.expand') : __('hata::content.form.rows.collapse')"
                        :tooltip="$folded ? __('hata::content.form.rows.expand') : __('hata::content.form.rows.collapse')"
                        data-test="{{ $test }}-toggle-{{ $index }}"
                    />
                @endif
                @if ($builder !== null)
                    <flux:icon :icon="$block?->icon ?? ($unknown ? 'question-mark-circle' : 'square-3-stack-3d')" variant="micro" class="ms-1 me-0.5 shrink-0 text-zinc-400 dark:text-zinc-500" />
                @endif
                <flux:heading size="sm" @class(['min-w-0 flex-1 truncate tabular-nums', 'font-normal text-zinc-500 dark:text-zinc-400' => $unknown]) data-sort-title data-test="{{ $test }}-header-{{ $index }}">{{ $field->itemHeader($item, $index, $labelKey) }}</flux:heading>
                @if ($rowHasErrors)
                    <span class="flex shrink-0 items-center gap-1 px-1 text-xs font-medium text-red-600 dark:text-red-400" data-test="{{ $test }}-row-{{ $index }}-errors">
                        <flux:icon.exclamation-circle variant="micro" />
                        <span @class(['sr-only' => ! $folded])>{{ __('hata::content.form.rows.has_errors') }}</span>
                    </span>
                @endif
                @if ($reorders || $removes || ($rowActions->has('clone') && $canAdd))
                    <div class="flex shrink-0 items-center gap-0.5">
                        @if ($reorders)
                            <flux:button size="sm" variant="ghost" icon="chevron-up" :disabled="$index === 0" wire:click="{{ $rowCall('reorder', ['item' => $rowKey, 'position' => $index - 1]) }}" :aria-label="__('hata::content.form.rows.move_up')" :tooltip="__('hata::content.form.rows.move_up')" data-test="{{ $test }}-up-{{ $index }}" />
                            <flux:button size="sm" variant="ghost" icon="chevron-down" :disabled="$index === $last" wire:click="{{ $rowCall('reorder', ['item' => $rowKey, 'position' => $index + 1]) }}" :aria-label="__('hata::content.form.rows.move_down')" :tooltip="__('hata::content.form.rows.move_down')" data-test="{{ $test }}-down-{{ $index }}" />
                        @endif
                        <x-hata::admin.row-actions data-test="{{ $test }}-actions-{{ $index }}">
                            @if ($rowActions->has('clone') && $canAdd && ! $unknown && $field->canAddItem($items, $item))
                                <flux:menu.item :icon="$rowActions['clone']->getIcon()" wire:click="{{ $rowCall('clone', ['item' => $rowKey]) }}" data-test="{{ $test }}-clone-{{ $index }}">{{ $rowActions['clone']->getLabel() }}</flux:menu.item>
                            @endif
                            @if ($removes)
                                <flux:menu.item :icon="$rowActions['delete']->getIcon()" variant="danger" wire:click="{{ $rowCall('delete', ['item' => $rowKey]) }}" data-test="{{ $test }}-remove-{{ $index }}">{{ $rowActions['delete']->getLabel() }}</flux:menu.item>
                            @endif
                        </x-hata::admin.row-actions>
                    </div>
                @endif
            </div>
            @if ($unknown)
                <flux:text class="px-4 pb-3 text-xs">{{ __('hata::content.form.builder.unknown_help') }}</flux:text>
            @elseif (! $folded)
                <div id="{{ $bodyId }}" @class(['space-y-5', 'p-4' => ! $nestedRows, 'p-3' => $nestedRows])>
                    @foreach ($field->fieldsOf($item) ?? [] as $subField)
                        <div wire:key="{{ $model }}-{{ $rowKey }}-{{ $index }}-{{ $subField->name }}" data-test="field-{{ $rowsPath }}-{{ $index }}-{{ $subField->name }}">
                            @include($subField->viewName(), [
                                'field' => $subField,
                                'model' => $dataModel.'.'.$subField->name,
                                'fieldKey' => $dataModel.'.'.$subField->name.'.'.$rowKey,
                                'fieldLabel' => $field->subFieldLabel($item, $subField, $labelKey),
                                'labelKey' => $field->subFieldLabelKey($item, $subField, $labelKey),
                                'nestedRows' => true,
                                'rowsPath' => $rowsPath.'.'.$index.'.'.$subField->name,
                                'readOnly' => $readOnly,
                                'images' => $images ?? [],
                                'locale' => $locale ?? null,
                            ])
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __("hata::content.form.{$texts}.empty") }}</flux:text>
        </div>
    @endforelse
    </div>

    <flux:error :name="$model" />

    @if ($field->getHelperText() !== null)
        <flux:description>{{ $field->getHelperText() }}</flux:description>
    @endif

    @if ($canAdd && $builder !== null)
        <flux:dropdown position="bottom" align="start">
            <flux:button size="sm" :icon="$rowActions['add']->getIcon()" icon:trailing="chevron-down" data-test="{{ $test }}-add">{{ $rowActions['add']->getLabel() }}</flux:button>

            <flux:menu>
                @foreach ($builder->blocks as $kind)
                    <flux:menu.item
                        :icon="$kind->icon ?? 'square-3-stack-3d'"
                        :disabled="! $builder->canAddBlock($items, $kind)"
                        wire:click="{{ $rowCall('add', ['type' => $kind->name]) }}"
                        data-test="{{ $test }}-add-{{ $kind->name }}"
                    >{{ $builder->blockLabel($kind, $labelKey) }}</flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>
    @elseif ($canAdd)
        <flux:button size="sm" :icon="$rowActions['add']->getIcon()" wire:click="{{ $rowCall('add') }}" data-test="{{ $test }}-add">{{ $rowActions['add']->getLabel() }}</flux:button>
    @endif
</div>
