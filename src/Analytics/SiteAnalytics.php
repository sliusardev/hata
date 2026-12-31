<?php

namespace Hata\Analytics;

use Hata\Blocks\BlockView;
use Hata\Blocks\MenuLink;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Throwable;

/**
 * What a public page prints for its trackers (partials/site/analytics, through `@hataHead`) and whether it asks for
 * consent. The same for every visitor: the browser decides (resources/js/consent.js), so pages may be cached. No query.
 */
final readonly class SiteAnalytics
{
    public function __construct(private Trackers $trackers) {}

    /**
     * The trackers of the current page: none on one that is not counted (`PageMeta::withoutTrackers()`), nor under a
     * theme preview, whoever draws the page.
     *
     * @return list<Tracker>
     */
    public function trackers(): array
    {
        $trackers = app(PageMeta::class)->hasTrackers() ? $this->trackers->active() : [];

        return $trackers === [] || app(Themes::class)->previewed() !== null ? [] : $trackers;
    }

    /**
     * Whether the current page asks its visitor: it has trackers and the site asks for consent.
     */
    public function asks(): bool
    {
        return (bool) config('hata.analytics.consent') && $this->trackers() !== [];
    }

    /**
     * What the script reads.
     *
     * @param  list<Tracker>  $trackers
     * @return array{ask: bool, trackers: list<array{key: string, script: string|null, start: string|null, event: string|null, cookies: list<string>}>}
     */
    public function data(array $trackers): array
    {
        return [
            'ask' => (bool) config('hata.analytics.consent'),
            'trackers' => array_map(fn (Tracker $tracker): array => [
                'key' => $tracker->key,
                'script' => $tracker->scriptUrl(),
                'start' => $tracker->startCode(),
                'event' => $tracker->eventCode(),
                'cookies' => $tracker->cookies,
            ], $trackers),
        ];
    }

    /**
     * The banner: the theme's `consent` view, else Hata's; Hata's too when the theme's throws.
     */
    public function banner(): string
    {
        $builtIn = 'hata::site.consent';
        $view = app(ThemeViews::class)->page('consent', $builtIn);
        $data = ['text' => $this->text(), 'privacyUrl' => $this->privacyUrl()];

        if ($view !== $builtIn) {
            try {
                return app(BlockView::class)->render($view, $data);
            } catch (Throwable $e) {
                app(Themes::class)->renderFailed($view, $e);
            }
        }

        return view('hata::site.consent', $data)->render();
    }

    /**
     * The banner's text in the page's language, Hata's own when the site has none.
     */
    private function text(): string
    {
        return $this->inLanguage('consent_text', app(ContentLocales::class)->current()->code) ?? (string) __('hata::analytics.text');
    }

    /**
     * The privacy page in the page's language, else the default language's.
     */
    private function privacyUrl(): ?string
    {
        $locales = app(ContentLocales::class);
        $link = $this->inLanguage('privacy_link', $locales->current()->code) ?? $this->inLanguage('privacy_link', $locales->defaultCode());

        if ($link === null || ! MenuLink::isAllowedUrl($link)) {
            return null;
        }

        return str_starts_with($link, '/') ? url($link) : $link;
    }

    private function inLanguage(string $setting, string $code): ?string
    {
        $texts = config('hata.analytics.'.$setting);
        $text = is_array($texts) ? ($texts[$code] ?? null) : null;

        return is_string($text) && trim($text) !== '' ? trim($text) : null;
    }
}
