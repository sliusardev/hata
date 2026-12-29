{{--
    The brand at the top of the app layout: the name and logo of the panel drawn (`name`, `logo`, an address), else the
    app's name and the site logo. With "logo without the name" on, a logo of the panel's or the site's own stands alone and
    larger, filling the header it sits in, its `alt` still naming it.
--}}
@props([
    'sidebar' => false,
    'name' => null,
    'logo' => null,
])

@php
    $brandName = $name ?? config('app.name', 'Laravel');
    // the default mark says nothing alone, so it keeps the name
    $alone = config('hata.panel.logo.hide_name') && ($logo !== null || \Hata\Support\Settings\SiteLogo::isCustom());
    $shownName = $alone ? null : $brandName;
    // the sidebar header has more room than the top bar
    $height = $alone ? ($sidebar ? 'h-14!' : 'h-12!') : 'h-8';
    $imageClass = $alone ? "{$height} max-w-52!" : $height;
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="$shownName" {{ $attributes->class([$height => $alone]) }}>
        <x-slot name="logo" class="{{ $height }} rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="{{ $imageClass }} w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo :class="$imageClass" />
            @endif
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$shownName" {{ $attributes->class([$height => $alone]) }}>
        <x-slot name="logo" class="{{ $height }} rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="{{ $imageClass }} w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo :class="$imageClass" />
            @endif
        </x-slot>
    </flux:brand>
@endif
