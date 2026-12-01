{{--
    One item of a menu items tree and, indented inside it, its children (this partial again). Receives $item (its form
    value), $path (its indexes, `0.2`), $level (1 to 3), $itemModel (its form path), $isFirst, $isLast and $canAdd,
    and from the tree: $field, $readOnly and $locale.
--}}
@php
    $children = array_values(array_filter((array) ($item['children'] ?? []), is_array(...)));
    $maxDepth = Hata\Support\Content\Fields\MenuItems::MAX_DEPTH;
    $canIndent = ! $isFirst && $level + Hata\Support\Content\Fields\MenuItems::height($item) <= $maxDepth;
    $name = $field->name;
@endphp

<div wire:key="{{ $field->name }}-item-{{ $item['id'] ?? $path }}" @class([
    'rounded-lg border border-zinc-200 dark:border-zinc-700',
    'bg-white dark:bg-zinc-900' => $level % 2 === 1,
    'bg-zinc-50 dark:bg-white/5' => $level % 2 === 0,
]) data-test="menu-item-{{ $name }}-{{ $path }}">
    <div class="flex items-start gap-2 p-3">
        <div class="grid min-w-0 flex-1 gap-3 lg:grid-cols-[minmax(0,13rem)_minmax(0,1fr)] lg:items-start">
            <div>
                <flux:input wire:model="{{ $itemModel }}.label" size="sm" :aria-label="__('hata::content.form.menu.label')" :placeholder="__('hata::content.form.menu.label_placeholder')" :disabled="$readOnly" maxlength="255" data-test="menu-item-label" />
                <flux:error :name="$itemModel.'.label'" />
            </div>
            @include('hata::partials.admin.content.fields.link-editor', ['model' => $itemModel.'.link', 'optional' => false])
        </div>

        @unless ($readOnly)
            <div class="flex shrink-0 items-center gap-0.5">
                <flux:button size="sm" variant="ghost" icon="chevron-up" :disabled="$isFirst" wire:click="moveMenuItem('{{ $name }}', '{{ $path }}', -1)" :aria-label="__('hata::content.form.menu.move_up')" :tooltip="__('hata::content.form.menu.move_up')" />
                <flux:button size="sm" variant="ghost" icon="chevron-down" :disabled="$isLast" wire:click="moveMenuItem('{{ $name }}', '{{ $path }}', 1)" :aria-label="__('hata::content.form.menu.move_down')" :tooltip="__('hata::content.form.menu.move_down')" />
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('hata::content.form.menu.actions')" data-test="menu-item-actions" />
                    <flux:menu>
                        @if ($level < $maxDepth && $canAdd)
                            <flux:menu.item icon="plus" wire:click="addMenuItem('{{ $name }}', '{{ $path }}')" data-test="menu-item-add-child">{{ __('hata::content.form.menu.add_child') }}</flux:menu.item>
                        @endif
                        @if ($canIndent)
                            <flux:menu.item icon="arrow-right" wire:click="indentMenuItem('{{ $name }}', '{{ $path }}')">{{ __('hata::content.form.menu.indent') }}</flux:menu.item>
                        @endif
                        @if ($level > 1)
                            <flux:menu.item icon="arrow-left" wire:click="outdentMenuItem('{{ $name }}', '{{ $path }}')">{{ __('hata::content.form.menu.outdent') }}</flux:menu.item>
                        @endif
                        <flux:menu.item icon="trash" variant="danger" wire:click="removeMenuItem('{{ $name }}', '{{ $path }}')">{{ $children === [] ? __('hata::content.form.menu.remove') : __('hata::content.form.menu.remove_with_children') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>
        @endunless
    </div>

    <flux:error :name="$itemModel.'.children'" />

    @if ($children !== [])
        <div class="space-y-2 pb-3 pe-3 ps-6 sm:ps-8" data-test="menu-item-{{ $name }}-{{ $path }}-children">
            @foreach ($children as $childIndex => $child)
                @include('hata::partials.admin.content.fields.menu-item', [
                    'item' => $child,
                    'path' => $path.'.'.$childIndex,
                    'level' => $level + 1,
                    'itemModel' => $itemModel.'.children.'.$childIndex,
                    'isFirst' => $childIndex === 0,
                    'isLast' => $childIndex === count($children) - 1,
                ])
            @endforeach
        </div>
    @endif
</div>
