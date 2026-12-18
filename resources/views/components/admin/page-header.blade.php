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
        <div class="flex flex-wrap items-center gap-2">
            @if ($widthToggle)
                <x-hata::admin.content-width-toggle />
            @endif
            @foreach ($headerActions as $headerAction)
                @if ($headerAction instanceof \Hata\Actions\ActionGroup)
                    <x-hata::actions.group :group="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-group-{{ $loop->index }}" />
                @else
                    <x-hata::actions.button :action="$headerAction" :context="['placement' => 'header']" size="base" wire:key="header-action-{{ $headerAction->getName() }}" data-test="{{ $headerAction->getExtraAttributes()['data-test'] ?? 'header-action-'.$headerAction->getName() }}" />
                @endif
            @endforeach
            {{ $actions ?? '' }}
        </div>
    @endif
</div>

@if ($actionScreen !== null && method_exists($actionScreen, 'claimActionModals'))
    <x-hata::actions.modal />
@endif

@if ($actionScreen instanceof \Hata\Widgets\HasPageWidgets)
    {{ $actionScreen->drawHeaderWidgets() }}
@endif
