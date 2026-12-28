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

    Each item of the actions is a button, an item of one "⋮" menu (the row menus' look, decision 35), or by the
    width: a button from `sm` up and an item of "⋮" on a phone. A header action chooses with `inMenu()` (always in
    "⋮") or `inMenu(false)` (always a button); not choosing, it goes by the width, unless it is `primary` (a button).
    A header `ActionGroup` in its "⋮" look joins the one menu, its actions set apart; a `button()` group stays a
    group. The slot's items are the page's own: `<x-slot:actions :primary="0|1">` counts its buttons that never fold
    (1 by default when it holds anything: its Save), and `<x-slot:menu :auto="n" :always="m">` holds its menu items,
    first in the menu: an item that goes by the width carries `sm:hidden group-data-expanded/header-actions:hidden`
    and its button `max-sm:group-data-collapsed/header-actions:hidden` (the record form's dialog buttons). The "⋮"
    shows on every width when anything is always in it, else only on a phone when something folds; nothing folds when
    the header holds a single item. A folded action is drawn twice (its button and its item, each mounting the same
    action through `mountAction`, so the one actions modal serves both); one always in "⋮" only as its item, with its
    own data-test. The width toggle, which changes nothing on a phone, is hidden there.

    On a page with a form (`Hata\Pages\Page`) the header itself offers the form's sections sent `inModal()`, before the
    slot's actions and first in "⋮", so a page's own view draws them with no call.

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
    // each header action: `button` (never folds), `menu` (always in "⋮") or `auto` (a button from `sm` up, an item of "⋮" below)
    $placeOf = fn ($headerAction): string => match (true) {
        $headerAction instanceof \Hata\Actions\ActionGroup => $headerAction->mergesIntoHeaderMenu() ? 'menu' : ($headerAction->getColor() === 'primary' && $headerAction->getView() === 'button' ? 'button' : 'auto'),
        $headerAction->getInMenu() !== null => $headerAction->getInMenu() ? 'menu' : 'button',
        default => $headerAction->getColor() === 'primary' ? 'button' : 'auto',
    };
    $places = array_map($placeOf, $headerActions);
    $placeCounts = array_count_values($places) + ['button' => 0, 'menu' => 0, 'auto' => 0];
    $slotButtons = isset($actions) && $actions->isNotEmpty() ? (int) $actions->attributes->get('primary', 1) : 0;
    $slotMenu = isset($menu) && $menu->isNotEmpty();
    $slotAuto = $slotMenu ? (int) $menu->attributes->get('auto', 0) : 0;
    $slotAlways = $slotMenu ? (int) $menu->attributes->get('always', 0) : 0;
    // a page's form sections opened in a flyout (`Section::inModal()`); the record form passes its own through the slots
    $sectionDialogs = $actionScreen instanceof \Hata\Pages\Page && $actionScreen->hasForm() ? $actionScreen->sectionDialogs() : [];
    $dialogCounts = array_count_values(array_column($sectionDialogs, 'place')) + ['button' => 0, 'menu' => 0, 'auto' => 0];
    $slotButtons += $dialogCounts['button'];
    $slotAuto += $dialogCounts['auto'];
    $slotAlways += $dialogCounts['menu'];
    $menuAlways = $placeCounts['menu'] + $slotAlways;
    $menuAuto = $placeCounts['auto'] + $slotAuto;
    // below `sm` the `auto` items fold into "⋮", unless the header holds a single item
    $folds = $menuAuto > 0 && $placeCounts['button'] + $slotButtons + $menuAuto + $menuAlways > 1;
    $showsMore = $menuAlways > 0 || $folds;
    // the line between the page's items and the actions: where both show
    $actionsInMenu = $placeCounts['menu'] + ($folds ? $placeCounts['auto'] : 0);
    $lineEverywhere = $slotAlways > 0 && $placeCounts['menu'] > 0;
    $lineOnPhone = $folds && $slotAuto + $slotAlways > 0 && $actionsInMenu > 0;
@endphp

<div {{ $attributes->class(['flex flex-wrap justify-between gap-4', 'items-end' => $backUrl !== null, 'items-start' => $backUrl === null]) }} data-test="page-header">
    {{-- from `sm` up a long title wraps in its own column, so the actions stay on the right beside it --}}
    <div class="min-w-0 sm:flex-1 sm:basis-64">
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

    @if ($widthToggle || $headerActions !== [] || $sectionDialogs !== [] || (isset($actions) && $actions->isNotEmpty()))
        <div class="group/header-actions flex flex-wrap items-center gap-2 ms-auto justify-end" @if ($folds) data-collapsed @else data-expanded @endif data-test="page-header-actions">
            @if ($widthToggle)
                <x-hata::admin.content-width-toggle class="max-sm:hidden" />
            @endif
            @foreach ($headerActions as $headerAction)
                @continue($places[$loop->index] === 'menu')
                {{-- an action folded into "⋮" below `sm` keeps its button from `sm` up (the wrapper adds no box) --}}
                <div @class(['contents', 'max-sm:hidden' => $folds && $places[$loop->index] === 'auto'])>
                    @if ($headerAction instanceof \Hata\Actions\ActionGroup)
                        <x-hata::actions.group :group="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-group-{{ $loop->index }}" />
                    @else
                        <x-hata::actions.button :action="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-action-{{ $headerAction->getName() }}" data-test="{{ $headerAction->getExtraAttributes()['data-test'] ?? 'header-action-'.$headerAction->getName() }}" />
                    @endif
                </div>
            @endforeach
            @include('hata::partials.admin.forms.section-dialog-buttons', ['sections' => $sectionDialogs])
            {{ $actions ?? '' }}
            @if ($showsMore)
                {{-- the page's menu items, then the actions: those always in "⋮", and below `sm` the folded ones (each mounting the same action as its button); a merged group's actions set apart --}}
                <flux:dropdown position="bottom" align="end" @class(['sm:hidden' => $menuAlways === 0]) data-test="header-more">
                    <flux:button variant="ghost" icon="ellipsis-vertical" :aria-label="__('hata::common.actions.more')" data-test="header-more-button" />
                    <flux:menu>
                        @include('hata::partials.admin.forms.section-dialog-items', ['sections' => $sectionDialogs])
                        {{ $menu ?? '' }}
                        @if ($lineEverywhere || $lineOnPhone)
                            {{-- Flux's separator does not merge a class into its own (a second class attribute the browser drops), so a phone-only line is wrapped --}}
                            @if ($lineEverywhere)
                                <flux:menu.separator />
                            @else
                                <div class="sm:hidden" data-test="header-more-line-phone"><flux:menu.separator /></div>
                            @endif
                        @endif
                        @php
                            // the folded ones first (the page's own actions, as their buttons stand), then those always in "⋮" (the built-in View on site, Replicate, Delete last)
                            $menuOrder = array_merge(
                                $folds ? array_keys(array_filter($places, fn (string $place): bool => $place === 'auto')) : [],
                                array_keys(array_filter($places, fn (string $place): bool => $place === 'menu')),
                            );
                            $actionDrawn = false;
                            $lastPlace = null;
                        @endphp
                        @foreach ($menuOrder as $menuIndex)
                            @php
                                $headerAction = $headerActions[$menuIndex];
                                $menuPlace = $places[$menuIndex];
                            @endphp
                            @if ($lastPlace === 'auto' && $menuPlace === 'menu')
                                {{-- between the folded actions (phone only) and those always here --}}
                                <div class="sm:hidden" data-test="header-more-line-phone"><flux:menu.separator /></div>
                            @elseif ($headerAction instanceof \Hata\Actions\ActionGroup && $menuPlace === 'menu' && $actionDrawn)
                                <flux:menu.separator />
                            @endif
                            @php
                                $lastPlace = $menuPlace;
                            @endphp
                            @php
                                $actionDrawn = true;
                            @endphp
                            @foreach ($headerAction instanceof \Hata\Actions\ActionGroup ? $headerAction->getActions() : [$headerAction] as $menuAction)
                                @if ($menuPlace === 'menu')
                                    {{-- drawn only here: its own data-test (a merged group's action keeps the group's `action-<name>`) --}}
                                    <x-hata::actions.button :action="$menuAction" :context="['placement' => 'header']" as="menu-item" wire:key="header-menu-action-{{ $menuAction->getName() }}" data-test="{{ $menuAction->getExtraAttributes()['data-test'] ?? ($headerAction instanceof \Hata\Actions\ActionGroup ? 'action-' : 'header-action-').$menuAction->getName() }}" />
                                @else
                                    <x-hata::actions.button :action="$menuAction" :context="['placement' => 'header']" as="menu-item" class="sm:hidden" wire:key="header-menu-action-{{ $menuAction->getName() }}" data-test="header-menu-action-{{ $menuAction->getName() }}" />
                                @endif
                            @endforeach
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
