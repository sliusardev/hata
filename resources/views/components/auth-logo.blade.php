{{-- The site's logo over a sign-in form, a link to the home page. --}}
<a href="{{ home_url() }}" {{ $attributes->class('flex flex-col items-center gap-2 font-medium') }} wire:navigate>
    <x-hata::site-logo class="h-9" />
    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
</a>
