{{--
    Full-screen admin layout without the sidebar, for editors that need the whole window (the crop page).
    Keeps the toast stack and the flash element of the sidebar layout, so toasts work the same way.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {!! app(\Hata\Panels\CurrentPanel::class)->isLightOnly() ? 'data-hata-light' : 'class="dark"' !!}>
    <head>
        @include('hata::partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        {{ $slot }}

        <x-hata::notifications.toasts />
        <x-hata::notifications.flash />

        @include('hata::partials.collapsed-cards-script')

        @fluxScripts
    </body>
</html>
