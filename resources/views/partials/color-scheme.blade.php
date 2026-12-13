{{-- The color scheme: the panel's colours (Panel::colors()) or the site settings'. Values are generated hex colors, never user text. --}}
@php
    $chromeColors = ($chromePanel ?? null)?->getColors();
    $colorSchemeCss = ($chromeColors !== null ? \Hata\Support\ColorScheme\ColorScheme::fromColors($chromeColors) : \Hata\Support\ColorScheme\ColorScheme::current())->css();
@endphp
@if ($colorSchemeCss !== '')
    <style id="color-scheme">{!! $colorSchemeCss !!}</style>
@endif
