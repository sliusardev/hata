{{--
    The page layout of every panel and of the account pages. Its chrome is the panel Panels::chromeFor() gives: the
    current panel, else the first the user may enter, else none (the site's name and logo, no menu, the logo linking
    to the home page). The panel's brand, logo, menu, top bar, colours and assets; its menu in a sidebar, or across
    the top (`header`) with topNavigation(). For a page in a cluster (Hata\Pages\ClusterNavigation, set by the page
    as it renders) with two or more tabs the user may open, the cluster's tab bar (<x-hata::admin.tabs>): above the
    page at the page's width (SubNavigationPosition::Top), or as a side list beside it (Start). One tab draws no bar.
--}}
@php
    $clusterNavigation = app(\Hata\Pages\ClusterNavigation::class);
    $clusterTabs = $clusterNavigation->cluster() !== null && auth()->user() instanceof \Hata\Contracts\HataUser
        ? $clusterNavigation->items(auth()->user())
        : [];

    $chromeUser = auth()->user() instanceof \Hata\Contracts\HataUser ? auth()->user() : null;
    $chromePanel = app(\Hata\Panels\Panels::class)->chromeFor($chromeUser);
    $chromeLogo = $chromePanel?->getBrandLogo();
    $chrome = [
        'title' => $title ?? null,
        'brandName' => $chromePanel?->getBrandName() ?? ($chromePanel === null || ! $chromePanel->isAdmin() ? site_name() : config('app.name', 'Laravel')),
        'brandLogo' => $chromeLogo instanceof \Closure ? $chromeLogo() : $chromeLogo,
        'brandHref' => $chromePanel?->route('dashboard') ?? home_url(),
    ];
@endphp

@if ($chromePanel?->hasTopNavigation())
    <x-hata::layouts.app.header :title="$chrome['title']" :chrome-panel="$chromePanel" :brand-name="$chrome['brandName']" :brand-logo="$chrome['brandLogo']" :brand-href="$chrome['brandHref']">
        @include('hata::partials.admin.layout-main')
    </x-hata::layouts.app.header>
@else
    <x-hata::layouts.app.sidebar :title="$chrome['title']" :chrome-panel="$chromePanel" :brand-name="$chrome['brandName']" :brand-logo="$chrome['brandLogo']" :brand-href="$chrome['brandHref']">
        @include('hata::partials.admin.layout-main')
    </x-hata::layouts.app.sidebar>
@endif
