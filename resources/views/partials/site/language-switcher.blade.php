{{--
    The public language switcher (what @hataLanguages prints): plain links in a <details>, no JavaScript. Every active
    language links to the current page in it when there is one (the alternates), else to that language's home page.
    The markup carries only its stable classes, never a look of its own: hata-languages (the <details>),
    hata-languages-current (the <summary>, with hata-languages-label for screen readers, the native name in
    hata-languages-name and the arrow hata-languages-icon), hata-languages-list and hata-languages-link (aria-current
    on the page's language). The summary and each link carry the language's code in data-code, for a theme that prints
    it (content: attr(data-code)). $classes adds a caller's own classes to a part, by its name: class (the <details>),
    current, label, name, icon, list, link; so one layout prints the switcher twice with two looks.
--}}
@php($contentLocales = app(Hata\Support\Localization\ContentLocales::class))
@php($languages = $contentLocales->switcher())
@php($classes ??= [])

@if (count($languages) > 1)
    <details class="{{ trim('hata-languages '.($classes['class'] ?? '')) }}" data-test="language-switcher">
        <summary data-code="{{ $contentLocales->current()->code }}" class="{{ trim('hata-languages-current '.($classes['current'] ?? '')) }}">
            <span class="{{ trim('hata-languages-label '.($classes['label'] ?? '')) }}">{{ __('hata::content.public.language') }}:</span>
            <span class="{{ trim('hata-languages-name '.($classes['name'] ?? '')) }}">{{ $contentLocales->current()->native }}</span>
            <svg class="{{ trim('hata-languages-icon '.($classes['icon'] ?? '')) }}" width="16" height="16" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
            </svg>
        </summary>

        <ul class="{{ trim('hata-languages-list '.($classes['list'] ?? '')) }}">
            @foreach ($languages as $language)
                <li>
                    <a
                        href="{{ $language['url'] }}"
                        data-code="{{ $language['code'] }}"
                        hreflang="{{ $language['hreflang'] }}"
                        lang="{{ $language['hreflang'] }}"
                        @if ($language['current']) aria-current="page" @endif
                        class="{{ trim('hata-languages-link '.($classes['link'] ?? '')) }}"
                    >{{ $language['name'] }}</a>
                </li>
            @endforeach
        </ul>
    </details>
@endif
