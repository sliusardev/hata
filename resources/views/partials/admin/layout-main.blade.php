{{--
    The main area of the app layout (layouts/app): the page, with its cluster's tab bar when it has one
    (`$clusterNavigation`, `$clusterTabs`).
--}}
<flux:main>
    @include('hata::partials.admin.security.mail-paused-bar')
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
