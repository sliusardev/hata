{{--
    The create control of a group's list (`Hata\Resources\ResourceGroup`, `ResourceListPage::createMembers()`): a button
    for the one member the user may create, a menu of the members when there are several (labelled by the group's
    `createLabel()`), and the member the list is narrowed to as the button with the others in a menu beside it.

    @var list<\Hata\Resources\Resource> $members  The members the user may create, the narrowed one first.
    @var \Hata\Resources\ResourceGroup $group
    @var \Hata\Resources\Resource|null $narrowed  The member the list is narrowed to.
    @var string|null $size
--}}
@php
    $size ??= null;
    $first = $members[0] ?? null;
@endphp

@if ($first !== null && (count($members) === 1 || $first === $narrowed))
    @if (count($members) === 1)
        <flux:button variant="primary" icon="plus" :size="$size" :href="$first->getUrl('create')" wire:navigate data-test="create-record">
            {{ $first->createLabel() }}
        </flux:button>
    @else
        <flux:button.group>
            <flux:button variant="primary" icon="plus" :size="$size" :href="$first->getUrl('create')" wire:navigate data-test="create-record">
                {{ $first->createLabel() }}
            </flux:button>
            <flux:dropdown position="bottom" align="end">
                <flux:button variant="primary" icon="chevron-down" :size="$size" :aria-label="__('hata::resources.list.create_other')" data-test="create-record-menu" />
                <flux:menu>
                    @foreach (array_slice($members, 1) as $member)
                        <flux:menu.item :icon="$member->navigationIcon()" :href="$member->getUrl('create')" wire:navigate wire:key="create-{{ $member->key() }}" data-test="create-record-{{ $member->key() }}">{{ $member->modelLabel() }}</flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
        </flux:button.group>
    @endif
@elseif ($first !== null)
    <flux:dropdown position="bottom" align="end">
        <flux:button variant="primary" icon="plus" icon:trailing="chevron-down" :size="$size" data-test="create-record-menu">
            {{ $group->createLabel() }}
        </flux:button>
        <flux:menu>
            @foreach ($members as $member)
                <flux:menu.item :icon="$member->navigationIcon()" :href="$member->getUrl('create')" wire:navigate wire:key="create-{{ $member->key() }}" data-test="create-record-{{ $member->key() }}">{{ $member->modelLabel() }}</flux:menu.item>
            @endforeach
        </flux:menu>
    </flux:dropdown>
@endif
