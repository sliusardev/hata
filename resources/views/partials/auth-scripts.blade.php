{{-- What a sign-in page needs before </body>, in each of Hata's layouts and in a theme's `auth.blade.php` (`@hataAuthScripts`). --}}
<x-hata::notifications.toasts />
<x-hata::notifications.flash />

@fluxScripts
