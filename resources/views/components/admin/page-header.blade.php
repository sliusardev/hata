{{--
    The header of an admin page: the title (h1), an optional description under it, an optional link back (to the
    list a form belongs to) above it, and the page's actions on the right (`<x-slot:actions>`). Shared by the resource
    list, create and edit pages and the pages (`Hata\Pages\Page`), so they read as one admin. Before the actions, the
    content width toggle of the page's <x-hata::admin.content> (`:width-toggle="false"` leaves it out). Under the
    title, `<x-slot:below>` holds anything that belongs to it (a record's translation chips). On a page in a cluster
    (Hata\Pages\ClusterNavigation) the cluster's title stands above the page's, as Filament's breadcrumb.

    Under the header, the header widgets of the screen it heads (Hata\Widgets\HasPageWidgets: a page, a resource's
    list or form; drawn once per render, none on any other screen), so a page's own view draws them with no call.

    On a screen that runs actions (Hata\Actions\Concerns\InteractsWithActions), its header actions
    (`getHeaderActions()` and a module's `Hata::headerActions()`) stand before the slot's, and the actions' modal is
    drawn under the header.

    Below `sm` (a phone) the actions fold: what is primary stays a button (the slot's, which a page counts with
    `<x-slot:actions :primary="0|1">`, 1 by default when it holds anything: its Save; and a header action or group
    coloured `primary`), and every other header action goes into one "⋮" menu (the row menus' look, decision 35), with
    the items of `<x-slot:menu :count="n">` (a page's own buttons, such as the record form's dialog buttons, which hide
    themselves with `max-sm:group-data-collapsed/header-actions:hidden`) before them. Each action is drawn once more as
    a menu item that mounts the same action (`mountAction`), so the actions' one modal serves both; the buttons are
    hidden below `sm`, the menu from `sm` up. With a single action in all there is no "⋮". The width toggle, which
    changes nothing on a phone, is hidden there. From `sm` up nothing changes.

    `heading`, `description`, `back-url` with `back-label`, `width-toggle`.
--}}
@props([
    'heading',
    'description' => null,
    'backUrl' => null,
    'backLabel' => null,
    'widthToggle' => true,
])

@php
    $clusterTitle = app(\Hata\Pages\ClusterNavigation::class)->title();
    $actionScreen = app('livewire')->current();
    $headerActions = $actionScreen !== null && method_exists($actionScreen, 'visibleActionsIn') ? $actionScreen->visibleActionsIn('header', ['placement' => 'header']) : [];
    // below `sm`: the primary actions stay buttons, the others fold into "⋮" with the page's `menu` items
    $isPrimary = fn ($headerAction): bool => $headerAction->getColor() === 'primary' && ($headerAction instanceof \Hata\Actions\Action || $headerAction->getView() === 'button');
    $primaryCount = count(array_filter($headerActions, $isPrimary)) + (isset($actions) && $actions->isNotEmpty() ? (int) $actions->attributes->get('primary', 1) : 0);
    $menuCount = count($headerActions) - count(array_filter($headerActions, $isPrimary)) + (isset($menu) && $menu->isNotEmpty() ? (int) $menu->attributes->get('count', 1) : 0);
    $folds = $menuCount > 0 && $primaryCount + $menuCount > 1;
@endphp

<div {{ $attributes->class(['flex flex-wrap justify-between gap-4', 'items-end' => $backUrl !== null, 'items-start' => $backUrl === null]) }} data-test="page-header">
    <div class="min-w-0">
        @if ($backUrl !== null)
            <a href="{{ $backUrl }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white" data-test="back-to-list">
                <flux:icon.arrow-left variant="micro" class="rtl:-scale-x-100" />
                {{ $backLabel }}
            </a>
        @endif
        @if ($clusterTitle !== null && $backUrl === null)
            <flux:text class="text-sm" data-test="page-cluster">{{ $clusterTitle }}</flux:text>
        @endif
        <flux:heading size="xl" level="1" :class="$backUrl !== null || $clusterTitle !== null ? 'mt-1 min-w-0 break-words' : 'min-w-0 break-words'">{{ $heading }}</flux:heading>
        @if (filled($description))
            <flux:subheading>{{ $description }}</flux:subheading>
        @endif
        @if (isset($below) && $below->isNotEmpty())
            <div class="mt-2">{{ $below }}</div>
        @endif
    </div>

    @if ($widthToggle || $headerActions !== [] || (isset($actions) && $actions->isNotEmpty()))
        <div class="group/header-actions flex flex-wrap items-center gap-2" @if ($folds) data-collapsed @endif data-test="page-header-actions">
            @if ($widthToggle)
                <x-hata::admin.content-width-toggle class="max-sm:hidden" />
            @endif
            @foreach ($headerActions as $headerAction)
                {{-- an action folded into "⋮" below `sm` keeps its button from `sm` up (the wrapper adds no box) --}}
                <div @class(['contents', 'max-sm:hidden' => $folds && ! $isPrimary($headerAction)])>
                    @if ($headerAction instanceof \Hata\Actions\ActionGroup)
                        <x-hata::actions.group :group="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-group-{{ $loop->index }}" />
                    @else
                        <x-hata::actions.button :action="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-action-{{ $headerAction->getName() }}" data-test="{{ $headerAction->getExtraAttributes()['data-test'] ?? 'header-action-'.$headerAction->getName() }}" />
                    @endif
                </div>
            @endforeach
            {{ $actions ?? '' }}
            @if ($folds)
                {{-- below `sm`: the page's menu items, then every header action but the primary ones, each item mounting the same action as its button; a group's actions set apart --}}
                @php
                    $menuItemsBefore = isset($menu) && $menu->isNotEmpty();
                @endphp
                <flux:dropdown position="bottom" align="end" class="sm:hidden" data-test="header-more">
                    <flux:button variant="ghost" icon="ellipsis-vertical" :aria-label="__('hata::common.actions.more')" data-test="header-more-button" />
                    <flux:menu>
                        {{ $menu ?? '' }}
                        @foreach (array_values(array_filter($headerActions, fn ($headerAction): bool => ! $isPrimary($headerAction))) as $headerAction)
                            @if ($menuItemsBefore && ($loop->first || $headerAction instanceof \Hata\Actions\ActionGroup))
                                <flux:menu.separator />
                            @endif
                            @foreach ($headerAction instanceof \Hata\Actions\ActionGroup ? $headerAction->getActions() : [$headerAction] as $menuAction)
                                <x-hata::actions.button :action="$menuAction" :context="['placement' => 'header']" as="menu-item" wire:key="header-menu-action-{{ $menuAction->getName() }}" data-test="header-menu-action-{{ $menuAction->getName() }}" />
                            @endforeach
                            @php
                                $menuItemsBefore = true;
                            @endphp
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @endif
        </div>
    @endif
</div>

@if ($actionScreen !== null && method_exists($actionScreen, 'claimActionModals'))
    <x-hata::actions.modal />
@endif

@if ($actionScreen instanceof \Hata\Widgets\HasPageWidgets)
    {{ $actionScreen->drawHeaderWidgets() }}
@endif
