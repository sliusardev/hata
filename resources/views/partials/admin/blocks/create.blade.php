{{--
    The Create control of the Blocks page: a button for the one type the user may create, a menu of the types when
    there are several, and the type the list is narrowed to as the button with the others in a menu beside it.

    @var list<\Hata\Support\Content\ContentType> $types  The types the user may create, the narrowed one first.
    @var string $narrowed  The type the list is narrowed to ('' for none).
    @var string|null $size
--}}
@php
    $size ??= null;
    $first = $types[0] ?? null;
@endphp

@if ($first !== null && (count($types) === 1 || $first->key() === $narrowed))
    @if (count($types) === 1)
        <flux:button variant="primary" icon="plus" :size="$size" :href="route('admin.content.create', ['type' => $first->key()])" wire:navigate data-test="create-block">
            {{ $first->createLabel() }}
        </flux:button>
    @else
        <flux:button.group>
            <flux:button variant="primary" icon="plus" :size="$size" :href="route('admin.content.create', ['type' => $first->key()])" wire:navigate data-test="create-block">
                {{ $first->createLabel() }}
            </flux:button>
            <flux:dropdown position="bottom" align="end">
                <flux:button variant="primary" icon="chevron-down" :size="$size" :aria-label="__('hata::blocks.list.create_other')" data-test="create-block-menu" />
                <flux:menu>
                    @foreach (array_slice($types, 1) as $type)
                        <flux:menu.item :icon="$type->icon()" :href="route('admin.content.create', ['type' => $type->key()])" wire:navigate wire:key="create-{{ $type->key() }}" data-test="create-block-{{ $type->key() }}">{{ $type->label() }}</flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
        </flux:button.group>
    @endif
@elseif ($first !== null)
    <flux:dropdown position="bottom" align="end">
        <flux:button variant="primary" icon="plus" icon:trailing="chevron-down" :size="$size" data-test="create-block-menu">
            {{ __('hata::blocks.list.create') }}
        </flux:button>
        <flux:menu>
            @foreach ($types as $type)
                <flux:menu.item :icon="$type->icon()" :href="route('admin.content.create', ['type' => $type->key()])" wire:navigate wire:key="create-{{ $type->key() }}" data-test="create-block-{{ $type->key() }}">{{ $type->label() }}</flux:menu.item>
            @endforeach
        </flux:menu>
    </flux:dropdown>
@endif
