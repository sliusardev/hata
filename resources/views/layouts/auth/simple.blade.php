{{-- The sign-in pages' plain layout: the logo over the form; on a picture the form stands on a card, so it stays readable. --}}
@php($image = app(\Hata\Support\Auth\AuthPage::class)->image())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('hata::partials.auth-head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        @if ($image)
            <div class="fixed inset-0" aria-hidden="true">
                <x-hata::auth-picture :image="$image" />
                <div class="absolute inset-0 bg-black/25 dark:bg-black/50"></div>
            </div>
        @endif
        <div class="relative flex min-h-svh flex-col items-center justify-center p-6 md:p-10">
            @if ($image)
                <div class="w-full max-w-md">
                    <div class="rounded-2xl border border-transparent bg-white px-6 py-8 text-stone-800 shadow-2xl sm:px-10 dark:border-stone-800 dark:bg-stone-950" data-test="auth-card">
                        <x-hata::auth-logo class="mb-6" />
                        {{ $slot }}
                    </div>
                </div>
            @else
                <div class="flex w-full max-w-sm flex-col gap-2">
                    <x-hata::auth-logo class="mb-1" />
                    <div class="flex flex-col gap-6">
                        {{ $slot }}
                    </div>
                </div>
            @endif
        </div>

        @include('hata::partials.auth-scripts')
    </body>
</html>
