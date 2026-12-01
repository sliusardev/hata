{{--
    A tree of menu items (`MenuItems`), up to three levels. Receives $field, $model (the form property), $readOnly and
    $locale. Each item is a card with its label and its link editor; its children sit indented inside it. Add, move,
    indent, outdent and remove are the page's HasMenuItemsTree actions, addressed by the field's name and the item's
    indexes (`0.2`). Every item is keyed by its id, so inputs stay with their item when items move.
--}}
@php
    $items = array_values(array_filter((array) data_get($this, $model), is_array(...)));
    $label = $fieldLabel ?? $field->labelText();
    $count = Hata\Support\Content\Fields\MenuItems::countItems($items);
    $canAdd = ! $readOnly && $count < $field->maxItems;
    $locale ??= app(Hata\Support\Localization\ContentLocales::class)->defaultCode();
@endphp

<div class="space-y-3" role="group" aria-label="{{ $label }}" data-test="menu-items-{{ $field->name }}">
    <div class="flex items-center justify-between gap-3">
        <flux:label>{{ $label }}</flux:label>
        <flux:text class="text-xs tabular-nums">{{ __('hata::content.form.menu.count', ['count' => $count, 'max' => $field->maxItems]) }}</flux:text>
    </div>

    @if ($items === [])
        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center dark:border-zinc-600">
            <flux:text class="text-sm">{{ __('hata::content.form.menu.empty') }}</flux:text>
        </div>
    @else
        <div class="space-y-2">
            @foreach ($items as $index => $item)
                @include('hata::partials.admin.content.fields.menu-item', [
                    'item' => $item,
                    'path' => (string) $index,
                    'level' => 1,
                    'itemModel' => $model.'.'.$index,
                    'isFirst' => $index === 0,
                    'isLast' => $index === count($items) - 1,
                    'canAdd' => $canAdd,
                ])
            @endforeach
        </div>
    @endif

    <flux:error :name="$model" />

    @if ($canAdd)
        <flux:button size="sm" icon="plus" wire:click="addMenuItem('{{ $field->name }}')" data-test="menu-items-{{ $field->name }}-add">{{ __('hata::content.form.menu.add') }}</flux:button>
    @endif
</div>
