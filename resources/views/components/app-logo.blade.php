{{--
    The brand at the top of the app layout: the name and logo of the panel drawn (`name`, `logo`, an address), else the
    app's name and the site logo. With "logo without the name" on, a logo of the panel's or the site's own stands alone, its
    `alt` still naming it.
--}}
@props([
    'sidebar' => false,
    'name' => null,
    'logo' => null,
])

@php
    $brandName = $name ?? config('app.name', 'Laravel');
    // the default mark says nothing alone, so it keeps the name
    $shownName = config('hata.panel.logo.hide_name') && ($logo !== null || \Hata\Support\Settings\SiteLogo::isCustom()) ? null : $brandName;
@endphp

@if($sidebar)
    <flux:sidebar.brand :name="$shownName" {{ $attributes }}>
        <x-slot name="logo" class="h-8 rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="h-8 w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo class="h-8" />
            @endif
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$shownName" {{ $attributes }}>
        <x-slot name="logo" class="h-8 rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="h-8 w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo class="h-8" />
            @endif
        </x-slot>
    </flux:brand>
@endif
