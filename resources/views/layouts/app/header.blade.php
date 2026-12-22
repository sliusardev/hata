@props([
    'title' => null,
    'chromePanel' => null,
    'brandName' => null,
    'brandLogo' => null,
    'brandHref' => null,
])

@php
    use Hata\Support\Translation\VendorTranslations;

    // the top navigation: with one group its rows side by side (a row with children opens them in a dropdown);
    // with more, a group of one row is that row, a larger group opens its rows in a dropdown under its label
    $navMenu = $chromePanel?->menu();
    $navGroups = $navMenu?->for(auth()->user()) ?? [];
    $navEntries = [];

    foreach ($navGroups as $groupKey => $group) {
        $rows = $navMenu->tree($group['items']);

        if (count($navGroups) === 1 || (count($rows) === 1 && $rows[0]['children'] === [])) {
            foreach ($rows as $row) {
                $navEntries[] = $row['children'] === []
                    ? ['item' => $row['item']]
                    : ['key' => $row['item']->key, 'label' => $row['item']->label, 'rows' => [$row]];
            }
        } else {
            $navEntries[] = ['key' => $groupKey, 'label' => $group['label'], 'rows' => $rows];
        }
    }

    $topbarItems = $chromePanel?->topbar()->for(auth()->user()) ?? ['start' => [], 'end' => []];
    $bellPanel = $chromePanel?->hasDatabaseNotifications() ? $chromePanel : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {!! app(\Hata\Panels\CurrentPanel::class)->isLightOnly() ? 'data-hata-light' : 'class="dark"' !!}>
    <head>
        @include('hata::partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:header container class="h-16 border-b border-sidebar-border bg-sidebar" data-test="panel-top-navigation">
            <flux:sidebar.toggle class="me-2 lg:hidden" icon="bars-2" inset="left" />

            @if ($chromePanel !== null)
                <x-hata::app-logo :name="$brandName" :logo="$brandLogo" :href="$brandHref" class="me-4" wire:navigate />
            @else
                <x-hata::app-logo :name="$brandName" :logo="$brandLogo" :href="$brandHref" class="me-4" />
            @endif

            <flux:navbar class="-mb-px max-lg:hidden" data-test="panel-top-navigation-items">
                @foreach ($navEntries as $entry)
                    @if (isset($entry['item']))
                        @php $isCurrent = $entry['item']->isCurrent(); @endphp
                        <flux:navbar.item :icon="$entry['item']->icon" :href="$entry['item']->url()" :current="$isCurrent" :badge="$entry['item']->badgeText()" wire:navigate wire:key="topnav-{{ $entry['item']->key }}">
                            {{ VendorTranslations::label($entry['item']->label) }}
                        </flux:navbar.item>
                    @else
                        @php
                            $holdsCurrent = collect($entry['rows'])->contains(
                                fn ($row) => $row['item']->isCurrent() || collect($row['children'])->contains(fn ($child) => $child->isCurrent()),
                            );
                        @endphp
                        <flux:dropdown position="bottom" align="start" wire:key="topnav-{{ $entry['key'] }}">
                            <flux:navbar.item icon:trailing="chevron-down" :current="$holdsCurrent">
                                {{ VendorTranslations::label($entry['label']) }}
                            </flux:navbar.item>

                            <flux:navmenu>
                                @foreach ($entry['rows'] as $row)
                                    <flux:navmenu.item :icon="$row['item']->icon" :href="$row['item']->url()" wire:navigate>
                                        {{ VendorTranslations::label($row['item']->label) }}
                                        @if (($rowBadge = $row['item']->badgeText()) !== null)<flux:navbar.badge class="ms-2">{{ $rowBadge }}</flux:navbar.badge>@endif
                                    </flux:navmenu.item>
                                    @foreach ($row['children'] as $child)
                                        <flux:navmenu.item :icon="$child->icon" :href="$child->url()" indent wire:navigate>
                                            {{ VendorTranslations::label($child->label) }}
                                            @if (($childBadge = $child->badgeText()) !== null)<flux:navbar.badge class="ms-2">{{ $childBadge }}</flux:navbar.badge>@endif
                                        </flux:navmenu.item>
                                    @endforeach
                                @endforeach
                            </flux:navmenu>
                        </flux:dropdown>
                    @endif
                @endforeach
            </flux:navbar>

            <flux:spacer />

            @if ($topbarItems['start'] !== [] || $topbarItems['end'] !== [])
                <div class="me-2 flex items-center gap-1 max-lg:hidden" data-test="admin-topbar">
                    @foreach ([...$topbarItems['start'], ...$topbarItems['end']] as $item)
                        @if ($item->component !== null)
                            <x-dynamic-component :component="$item->component" wire:key="topbar-{{ $item->key }}" />
                        @else
                            <flux:button variant="ghost" size="sm" :icon="$item->icon" :href="$item->href()"
                                :target="$item->newTab ? '_blank' : null" :rel="$item->newTab ? 'noopener' : null"
                                wire:key="topbar-{{ $item->key }}">
                                {{ VendorTranslations::label($item->label) }}
                            </flux:button>
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($bellPanel !== null)
                <div class="me-2 flex items-center">
                    @include('hata::partials.admin.bell', ['panel' => $bellPanel])
                </div>
            @endif

            @include('hata::partials.admin.user-dropdown', ['position' => 'bottom'])
        </flux:header>

        <!-- Mobile menu -->
        <flux:sidebar collapsible="mobile" sticky class="gap-0! border-e border-sidebar-border bg-sidebar p-0! lg:hidden">
            <flux:sidebar.header class="h-16 shrink-0 border-b border-sidebar-border px-4">
                <x-hata::app-logo :sidebar="true" :name="$brandName" :logo="$brandLogo" :href="$brandHref" />
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            @if ($chromePanel !== null)
                @include('hata::partials.admin.menu', ['menu' => $navMenu])
            @endif

            <flux:spacer />

            <flux:sidebar.nav class="px-3 pb-2">
                <flux:sidebar.item icon="arrow-top-right-on-square" :href="home_url()" target="_blank">
                    {{ __('hata::navigation.view_site') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>
        </flux:sidebar>

        {{ $slot }}

        <x-hata::notifications.toasts />
        <x-hata::notifications.flash />

        @include('hata::partials.media-direct-probe')

        @include('hata::partials.collapsed-cards-script')

        @fluxScripts
    </body>
</html>
