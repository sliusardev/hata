{{--
    The brand at the top of the app layout: the name and logo of the panel drawn (`name`, `logo`, an address), else the
    app's name and the site logo.
--}}
@props([
    'sidebar' => false,
    'name' => null,
    'logo' => null,
])

@php($brandName = $name ?? config('app.name', 'Laravel'))

@if($sidebar)
    <flux:sidebar.brand :name="$brandName" {{ $attributes }}>
        <x-slot name="logo" class="h-8 rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="h-8 w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo class="h-8" />
            @endif
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="$brandName" {{ $attributes }}>
        <x-slot name="logo" class="h-8 rounded-none">
            @if ($logo !== null)
                <img src="{{ $logo }}" alt="{{ $brandName }}" class="h-8 w-auto max-w-40 object-contain" />
            @else
                <x-hata::site-logo class="h-8" />
            @endif
        </x-slot>
    </flux:brand>
@endif
