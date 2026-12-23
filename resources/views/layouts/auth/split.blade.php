{{-- The sign-in pages in two halves: the picture (or the site's colour) with the heading and text, and the form; on a phone the form alone. --}}
@php
    $authPage = app(\Hata\Support\Auth\AuthPage::class);
    $image = $authPage->image();
    $heading = $authPage->heading() ?? site_name();
    $text = $authPage->text();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('hata::partials.auth-head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="grid min-h-dvh lg:grid-cols-2">
            <div class="relative hidden overflow-hidden text-white lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col" style="background: linear-gradient(to bottom right, color-mix(in oklab, var(--color-accent) 35%, #0a0a0a), #0a0a0a)" data-test="auth-aside">
                @if ($image)
                    <x-hata::auth-picture :image="$image" />
                    <div class="absolute inset-x-0 top-0 h-40 bg-linear-to-b from-black/35 to-transparent"></div>
                @endif

                <a href="{{ home_url() }}" class="relative self-start p-10 xl:p-14" wire:navigate>
                    <x-hata::site-logo variant="dark" class="h-10" />
                    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                </a>

                {{-- the shade is the text's own, so it grows with the text and leaves the rest of the picture clear --}}
                <div @class(['relative mt-auto space-y-4 p-10 xl:p-14', 'bg-linear-to-t from-black/85 via-black/65 via-55% to-transparent pt-36! xl:pt-36!' => $image])>
                    <p class="max-w-xl text-3xl font-semibold tracking-tight text-balance xl:text-4xl">{{ $heading }}</p>
                    @if ($text)
                        <p class="max-w-xl text-lg/relaxed whitespace-pre-line text-white/85">{{ $text }}</p>
                    @endif
                </div>
            </div>

            <div class="flex flex-col items-center justify-center p-6 sm:p-10">
                <div class="w-full max-w-sm space-y-6">
                    <x-hata::auth-logo class="lg:hidden" />
                    {{ $slot }}
                </div>
            </div>
        </div>

        @include('hata::partials.auth-scripts')
    </body>
</html>
