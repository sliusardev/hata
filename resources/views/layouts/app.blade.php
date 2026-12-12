{{--
    The admin's page layout. For a page in a cluster (Hata\Pages\ClusterNavigation, set by the page as it renders)
    with two or more tabs the user may open, the cluster's tab bar (<x-hata::admin.tabs>): above the page at the
    page's width (SubNavigationPosition::Top), or as a side list beside it (Start). One tab draws no bar.
--}}
@php
    $clusterNavigation = app(\Hata\Pages\ClusterNavigation::class);
    $clusterTabs = $clusterNavigation->cluster() !== null && auth()->user() instanceof \Hata\Contracts\HataUser
        ? $clusterNavigation->items(auth()->user())
        : [];
@endphp

<x-hata::layouts.app.sidebar :title="$title ?? null">
    <flux:main>
        @if (count($clusterTabs) < 2)
            {{ $slot }}
        @elseif ($clusterNavigation->position() === \Hata\Pages\SubNavigationPosition::Start)
            <div class="flex flex-col gap-6 md:flex-row md:items-start" data-cluster-position="start">
                <x-hata::admin.tabs :items="$clusterTabs" vertical name="cluster-tab" :label="$clusterNavigation->title()" />
                <div class="min-w-0 flex-1">
                    {{ $slot }}
                </div>
            </div>
        @else
            @php($clusterWidth = $clusterNavigation->width())
            <div class="{{ $clusterWidth->classes() }} mb-6" data-content-width="{{ $clusterWidth->storageKey() }}" data-cluster-position="top">
                <x-hata::admin.tabs :items="$clusterTabs" name="cluster-tab" :label="$clusterNavigation->title()" />
            </div>
            {{ $slot }}
        @endif
    </flux:main>
</x-hata::layouts.app.sidebar>
