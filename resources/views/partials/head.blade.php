{{--
    The head of the admin, the account pages and the sign-in pages. Inside the app layout `$chromePanel` is the panel
    whose chrome is drawn (Panels::chromeFor()) and `$brandName` its name: the panel's assets and colours, else (sign-in,
    a user with no panel) the admin's assets and the site's colours, as before panels. The look the panel sets in code
    (font(), favicon(), darkMode()) is read from the same panel, the current one, else the admin; darkMode(false) only
    on the panel's own pages (CurrentPanel::isLightOnly(), which the layouts mark on <html>).
--}}
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@php
    $headBrand = $brandName ?? config('app.name', 'Laravel');
    $headPanel = ($chromePanel ?? null) ?? app(\Hata\Panels\CurrentPanel::class)->get();
    $lookPanel = $headPanel ?? app(\Hata\Panels\Panels::class)->find('admin');
    $headFavicon = $lookPanel?->getFavicon();
    $headFont = $lookPanel?->getFontFamily();
@endphp
<title>
    {{ filled($title ?? null) ? \Hata\Support\Translation\VendorTranslations::label($title).' - '.$headBrand : $headBrand }}
</title>

@if ($headFavicon !== null)
    <link rel="icon" href="{{ $headFavicon }}">
@else
    @include('hata::partials.favicons')
@endif

@if ($headFont === null)
    @hataFonts
@endif

@hataAssets(['resources/css/app.css', 'resources/js/app.js'])
{{ ($headPanel?->assets() ?? app(Hata\Support\Admin\AdminAssets::class))->tags() }}
@if ($headFont !== null)
    @if ($lookPanel->hasBunnyFont())
        <link rel="preconnect" href="https://fonts.bunny.net">
    @endif
    <link rel="stylesheet" href="{{ $lookPanel->getFontUrl() }}">
    <style>:root { --font-sans: '{{ $headFont }}', ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'; }</style>
@endif
@include('hata::partials.color-scheme')
@fluxAppearance
@if (app(\Hata\Panels\Panels::class)->hasLightOnlyPanel() || ($authPage ?? false))
    {{-- a panel is always light (darkMode(false)), or a theme's sign-in page is: on its pages (<html data-hata-light>, also after wire:navigate swaps it) the stored appearance is neither applied nor saved --}}
    <script>(apply => window.Flux.applyAppearance = appearance => document.documentElement.hasAttribute('data-hata-light') ? document.documentElement.classList.remove('dark') : apply(appearance))(window.Flux.applyAppearance); if (document.documentElement.hasAttribute('data-hata-light')) document.documentElement.classList.remove('dark')</script>
@endif
