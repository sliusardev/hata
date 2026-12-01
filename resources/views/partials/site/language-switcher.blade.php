{{--
    The public language switcher (what @hataLanguages prints): plain links in a <details>, no JavaScript. Every active
    language links to the current page in it when there is one (the alternates), else to that language's home page.
    A theme prints it as it is and styles its stable classes: hata-languages (the <details>), hata-languages-current
    (the <summary>, the native name in hata-languages-name), hata-languages-list and hata-languages-link
    (aria-current on the page's language). The summary and each link carry the language's code in data-code, for a
    theme that prints it (content: attr(data-code)).
--}}
@php($contentLocales = app(Hata\Support\Localization\ContentLocales::class))
@php($languages = $contentLocales->switcher())

@if (count($languages) > 1)
    <details class="hata-languages group relative shrink-0" data-test="language-switcher">
        <summary data-code="{{ $contentLocales->current()->code }}" class="hata-languages-current flex cursor-pointer list-none items-center gap-1.5 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden">
            <span class="hata-languages-label sr-only">{{ __('hata::content.public.language') }}:</span>
            <span class="hata-languages-name">{{ $contentLocales->current()->native }}</span>
            <svg class="size-4 text-zinc-400 transition group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
            </svg>
        </summary>

        <ul class="hata-languages-list absolute end-0 z-10 mt-2 max-h-80 min-w-44 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
            @foreach ($languages as $language)
                <li>
                    <a
                        href="{{ $language['url'] }}"
                        data-code="{{ $language['code'] }}"
                        hreflang="{{ $language['hreflang'] }}"
                        lang="{{ $language['hreflang'] }}"
                        @if ($language['current']) aria-current="page" @endif
                        @class([
                            'hata-languages-link block rounded-lg px-3 py-2 text-sm',
                            'bg-zinc-100 font-medium text-zinc-900 dark:bg-zinc-700 dark:text-white' => $language['current'],
                            'text-zinc-700 hover:bg-zinc-50 dark:text-zinc-200 dark:hover:bg-zinc-700/60' => ! $language['current'],
                        ])
                    >{{ $language['name'] }}</a>
                </li>
            @endforeach
        </ul>
    </details>
@endif
