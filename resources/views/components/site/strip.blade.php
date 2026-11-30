@props(['test' => null, 'modifier' => null])
{{--
    The amber strip over the public site that only an editor sees (the preview strip, the home page's hint).
    `hata-strip`, `hata-strip--<modifier>` and `hata-strip__inner` are stable classes a theme styles it by
    (docs/specs/themes.md); the Tailwind classes are the built-in look.
--}}
<div class="hata-strip{{ $modifier ? ' hata-strip--'.$modifier : '' }} border-b border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200" @if ($test) data-test="{{ $test }}" @endif>
    <div class="hata-strip__inner mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5 text-sm sm:px-6">
        {{ $slot }}
    </div>
</div>
