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
            <div class="relative hidden overflow-hidden text-white lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col lg:p-10 xl:p-14" style="background: linear-gradient(to bottom right, color-mix(in oklab, var(--color-accent) 35%, #0a0a0a), #0a0a0a)" data-test="auth-aside">
                @if ($image)
                    <x-hata::auth-picture :image="$image" />
                    <div class="absolute inset-0 bg-linear-to-t from-black/90 via-black/60 via-40% to-black/30"></div>
                @endif

                <a href="{{ home_url() }}" class="relative self-start" wire:navigate>
                    <x-hata::site-logo variant="dark" class="h-10" />
                    <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                </a>

                <div class="relative mt-auto max-w-xl space-y-4">
                    <p class="text-3xl font-semibold tracking-tight text-balance xl:text-4xl">{{ $heading }}</p>
                    @if ($text)
                        <p class="text-lg/relaxed whitespace-pre-line text-white/85">{{ $text }}</p>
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
