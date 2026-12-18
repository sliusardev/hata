@props([
    'title' => null,
    'chromePanel' => null,
    'brandName' => null,
    'brandLogo' => null,
    'brandHref' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('hata::partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="gap-0! border-e border-sidebar-border bg-sidebar p-0!">
            <flux:sidebar.header class="h-16 shrink-0 border-b border-sidebar-border px-4">
                @if ($chromePanel !== null)
                    <x-hata::app-logo :sidebar="true" :name="$brandName" :logo="$brandLogo" :href="$brandHref" wire:navigate />
                @else
                    <x-hata::app-logo :sidebar="true" :name="$brandName" :logo="$brandLogo" :href="$brandHref" />
                @endif
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @if ($chromePanel !== null)
                @include('hata::partials.admin.menu', ['menu' => $chromePanel->menu()])
            @endif

            <flux:spacer />

            <flux:sidebar.nav class="px-3 pb-2 lg:hidden">
                <flux:sidebar.item icon="arrow-top-right-on-square" :href="home_url()" target="_blank">
                    {{ __('hata::navigation.view_site') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <div class="hidden border-t border-sidebar-border p-3 lg:block">
                <x-hata::desktop-user-menu :name="auth()->user()->name" />
            </div>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            @include('hata::partials.admin.user-dropdown')
        </flux:header>

        <!-- Desktop top bar -->
        @php($topbarItems = $chromePanel?->topbar()->for(auth()->user()) ?? ['start' => [], 'end' => []])
        @if ($topbarItems['start'] !== [] || $topbarItems['end'] !== [])
            <flux:header class="h-16 border-b border-sidebar-border max-lg:hidden" data-test="admin-topbar">
                @include('hata::partials.admin.topbar', ['topbar' => $topbarItems])
            </flux:header>
        @endif

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-hata::notifications.toasts />
        <x-hata::notifications.flash />

        <x-hata::flash-toast />
        @include('hata::partials.media-direct-probe')

        @include('hata::partials.collapsed-cards-script')

        @fluxScripts
    </body>
</html>
