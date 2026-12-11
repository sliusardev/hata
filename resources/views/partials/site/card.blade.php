{{--
    One card of a public list: a picture, a title linking to the record, a date and a short text.
    Receives $url, $title, $image (a Media or null), and optionally $date (a moment) and $text. Makes no query.
--}}
<li>
    <a href="{{ $url }}" class="group block">
        @if ($image?->isImage())
            <img src="{{ $image->thumbUrl() ?? $image->url() }}" alt="{{ $image->altFor(app()->getLocale()) }}" loading="lazy" decoding="async" class="mb-3 aspect-[3/2] w-full rounded-xl bg-zinc-100 object-cover dark:bg-zinc-800">
        @endif
        <h2 class="text-lg font-semibold leading-snug text-zinc-900 group-hover:underline dark:text-white">{{ $title }}</h2>
    </a>
    @if (($date ?? null) !== null)
        <time datetime="{{ $date->toDateString() }}" class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">{{ $date->tz(config('hata.panel.timezone'))->isoFormat('LL') }}</time>
    @endif
    @if (filled($text ?? null))
        <p class="mt-2 text-zinc-600 dark:text-zinc-300">{{ $text }}</p>
    @endif
</li>
