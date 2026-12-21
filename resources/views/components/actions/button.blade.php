{{--
    One action (Hata\Actions\Action) as drawn in its place: a link to its address (`url()`: `wire:navigate`, or a new
    tab), else a button that mounts it through the component's runner (`mountAction(name, {}, context)`). As a button
    (`button()`, by default outside a menu), a quiet link (`link()`), an icon alone (`iconButton()`, labelled for screen
    readers and by its tooltip), or, with `as="item"`, an item of a dropdown menu. A disabled action is drawn, not
    clickable; a disabled menu item with a tooltip draws the tooltip's text in its place (why it is off). The action must be given what it is drawn for first (the component's `visibleActionsIn()` does).

    Props: `action`, `context` (the placement's context, sent back to the runner), optional `arguments` (sent with the
    mount: a list's row actions name their item), `as` ('item' in a menu, 'menu-item' an item even for an action that
    chose a button look: the page header's "⋮" on a phone; 'iconButton' draws an action that chose no look
    as an icon alone), `size` (Flux's: `sm` by default, `xs`, `base`).
--}}
@props([
    'action',
    'context' => [],
    'arguments' => [],
    'as' => null,
    'size' => 'sm',
])

@php
    // the page header's "⋮" on a phone: always an item, whatever look the action chose for its button
    $forceItem = $as === 'menu-item';
    $as = $forceItem ? 'item' : $as;
    $label = $action->getLabel();
    $icon = $action->getIcon();
    $color = $action->getColor();
    $view = ($forceItem ? null : $action->getView()) ?? match ($as) {
        'item' => 'item',
        'iconButton' => 'iconButton',
        default => 'button',
    };
    $url = $action->hasUrl() ? $action->getUrl() : null;
    $newTab = $action->shouldOpenUrlInNewTab();
    $disabled = $action->isDisabled();
    $tooltip = $action->getTooltip();
    $click = $url === null && ! $disabled ? 'mountAction('.\Illuminate\Support\Js::from($action->getName()).', '.($arguments === [] ? '{}' : \Illuminate\Support\Js::from((object) $arguments)).', '.\Illuminate\Support\Js::from($context).')' : null;
    $variant = match (true) {
        $view === 'button' && $color === 'primary' => 'primary',
        $view === 'button' && $color === 'danger' => 'danger',
        $view === 'button' && ! $action->isOutlined() && in_array($color, ['success', 'warning', 'info'], true) => 'filled',
        $view === 'button' => 'outline',
        default => 'ghost',
    };
    $extra = $action->getExtraAttributes();
    $iconAfter = $action->getIconPosition() === 'after';
    $square = $view === 'iconButton';
    // `wire:` attributes go through the attribute bag: a Blade directive inside a component's tag is not compiled
    $wireAttributes = array_filter([
        'wire:navigate' => $url !== null && ! $newTab ? true : null,
        'wire:click' => $click,
    ], fn ($value): bool => $value !== null);
    $tone = match ($color) {
        'danger' => 'text-red-600! dark:text-red-400!',
        'success' => 'text-emerald-600! dark:text-emerald-400!',
        'warning' => 'text-amber-600! dark:text-amber-400!',
        default => null,
    };
@endphp

@if ($as === 'item' && $disabled && $tooltip !== null)
    {{-- a disabled menu item that says why: the reason in its place (View on site in a switched-off language) --}}
    <p {{ $attributes->class('max-w-60 px-2 py-1.5 text-xs text-zinc-500 dark:text-zinc-400') }}>{{ $tooltip }}</p>
@elseif ($as === 'item' && ($forceItem || ! in_array($action->getView(), ['button', 'iconButton'], true)))
    <flux:menu.item
        :icon="$icon"
        :variant="$color === 'danger' ? 'danger' : null"
        :href="$url"
        :target="$url !== null && $newTab ? '_blank' : null"
        :disabled="$disabled"
        {{ $attributes->merge([...$extra, ...$wireAttributes]) }}
    >{{ $label }}</flux:menu.item>
@else
    @php
        $button = $square ? null : $label;
    @endphp
    @if ($tooltip !== null || $square)
        <flux:tooltip :content="$tooltip ?? $label">
            <flux:button
                :size="$size"
                :variant="$variant"
                :icon="$iconAfter ? null : $icon"
                :icon-trailing="$iconAfter ? $icon : null"
                :square="$square"
                :aria-label="$label"
                :href="$url"
                :target="$url !== null && $newTab ? '_blank' : null"
                :disabled="$disabled"
                @class([$tone => $variant === 'ghost' && $tone !== null])
                {{ $attributes->merge([...$extra, ...$wireAttributes]) }}
            >{{ $button }}</flux:button>
        </flux:tooltip>
    @else
        <flux:button
            :size="$size"
            :variant="$variant"
            :icon="$iconAfter ? null : $icon"
            :icon-trailing="$iconAfter ? $icon : null"
            :href="$url"
            :target="$url !== null && $newTab ? '_blank' : null"
            :disabled="$disabled"
            @class([$tone => $variant === 'ghost' && $tone !== null])
            {{ $attributes->merge([...$extra, ...$wireAttributes]) }}
        >{{ $button }}</flux:button>
    @endif
@endif
