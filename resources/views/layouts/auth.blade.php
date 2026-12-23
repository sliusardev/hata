{{--
    The frame of the six sign-in pages (Hata\Support\Auth\AuthPage): the theme's `auth.blade.php`, else the layout chosen in
    Site settings → Appearance. The form is always the page's own.
--}}
@php
    $authPage = app(\Hata\Support\Auth\AuthPage::class);
    $themedPage = $authPage->themed($slot, $title ?? null);
@endphp
@if ($themedPage !== null)
{!! $themedPage !!}
@else
<x-dynamic-component :component="'hata::layouts.auth.'.$authPage->layout()" :title="$title ?? null">
    {{ $slot }}
</x-dynamic-component>
@endif
