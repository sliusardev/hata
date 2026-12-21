{{--
    An action group (Hata\Actions\ActionGroup): a dropdown of its actions (a "⋮" icon button by default, or its
    `label()`/`icon()` as a button), or with `dropdown(false)` its actions inline, set apart by a divider. Each action
    is drawn by `<x-hata::actions.button>` with the context it is sent back with.

    Props: `group` (its actions those the user sees, `InteractsWithActions::visibleActionsIn()`), `context`, optional
    `size`.
--}}
@props([
    'group',
    'context' => [],
    'size' => 'sm',
])

@if ($group->isDropdown())
    @php
        [$position, $align] = explode('-', $group->getDropdownPlacement());
        $groupLabel = $group->getLabel() !== null ? \Hata\Support\Translation\VendorTranslations::label($group->getLabel()) : __('hata::common.actions.more');
        $asButton = $group->getView() === 'button';
    @endphp
    <flux:dropdown :position="$position" :align="$align" {{ $attributes }}>
        @if ($asButton)
            <flux:button :size="$size" :variant="$group->getColor() === 'primary' ? 'primary' : 'outline'" :icon="$group->getIcon() !== 'ellipsis-vertical' ? $group->getIcon() : null" icon:trailing="chevron-down">{{ $groupLabel }}</flux:button>
        @else
            <flux:button :size="$size" variant="ghost" :icon="$group->getIcon() ?? 'ellipsis-vertical'" :aria-label="$group->getTooltip() ?? $groupLabel" />
        @endif

        <flux:menu>
            @foreach ($group->getActions() as $groupAction)
                <x-hata::actions.button :action="$groupAction" :context="$context" as="item" wire:key="action-{{ $groupAction->getName() }}" data-test="action-{{ $groupAction->getName() }}" />
            @endforeach
        </flux:menu>
    </flux:dropdown>
@else
    <div {{ $attributes->class('flex items-center gap-1 border-s border-zinc-200 ps-2 dark:border-zinc-700') }}>
        @foreach ($group->getActions() as $groupAction)
            <x-hata::actions.button :action="$groupAction" :context="$context" :size="$size" wire:key="action-{{ $groupAction->getName() }}" data-test="action-{{ $groupAction->getName() }}" />
        @endforeach
    </div>
@endif
