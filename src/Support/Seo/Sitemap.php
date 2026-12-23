<?php

namespace Hata\Support\Seo;

use Carbon\CarbonImmutable;
use Generator;
use Hata\Features\Features;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\HomePage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\Resources\ResourceSource;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The content of `/sitemap.xml`: every public address of every active language, the homes and then every public
 * source's (`Hata::publicSources()`), built on request. Resolve it per request (it holds the request-scoped
 * `HomePage`).
 */
class Sitemap
{
    public function __construct(
        private readonly ContentLocales $locales,
        private readonly PublicSources $sources,
        private readonly HomePage $home,
        private readonly Themes $themes,
        private readonly ThemeViews $views,
        private readonly SiteSettings $settings,
        private readonly ContentTypes $types,
    ) {}

    /**
     * The settings whose change changes the sitemap. Others are left out: the media probe rewrites its stored-only
     * settings every 30 minutes to a day.
     */
    public const array SETTINGS = ['content_locales', 'content_default_locale', 'content_prefix_default', 'content_disabled_types', Features::SETTING, Themes::SETTING];

    /**
     * A stored-only setting `SiteSettings::put()` rewrites whenever one of SETTINGS is stored or removed: a removed
     * row leaves no `updated_at` to read.
     */
    public const string CHANGED_SETTING = 'sitemap_changed_at';

    /**
     * When the sitemap last changed, by one query: the latest of every record's `updated_at` (trashed ones too: a
     * trash sets it), the latest `published_at` that has come (a scheduled record goes live without a write), the
     * groups' `updated_at` (linking and unlinking translations touch them, not the records) and the `updated_at` of
     * the settings in SETTINGS and of the marker CHANGED_SETTING (which also moves when one of them is removed). Null
     * on a site with none of them.
     */
    public function lastModified(): ?CarbonImmutable
    {
        $row = DB::query()
            ->selectSub(DB::table('entries')->selectRaw('max(updated_at)'), 'entry_updated')
            ->selectSub(DB::table('entries')->selectRaw('max(published_at)')->where('published_at', '<=', now()), 'entry_published')
            ->selectSub(DB::table('entry_groups')->selectRaw('max(updated_at)'), 'group_updated')
            ->selectSub(DB::table('settings')->selectRaw('max(updated_at)')->whereIn('key', [...self::SETTINGS, self::CHANGED_SETTING]), 'setting_updated')
            ->first();

        $moments = (array) $row;

        foreach ($this->sources->all() as $source) {
            $moments[] = $source->lastModified();
        }

        return self::latest($moments);
    }

    /**
     * Everything the lines are made of, as one short text that changes when any of it does (`SitemapFile` keeps the
     * finished XML under it): the last change, the address asked at, the languages, the settings and features as this
     * request applies them (they may still be cached when their row has changed), the theme's home, the deployed code
     * with its config, the number of records and the newest (a delete for good moves no `updated_at`; one query, none without a content type) and
     * each source's own version. Null when a source cannot tell.
     */
    public function version(CarbonImmutable $modified): ?string
    {
        $active = $this->locales->activeCodes();
        $sources = [];

        foreach ($this->sources->all() as $source) {
            $version = $source->sitemapVersion($active);

            if ($version === null) {
                return null;
            }

            $sources[$source->key] = $version;
        }

        $languages = [];

        foreach ($this->locales->active() as $language) {
            $languages[] = [$language->code, $language->hreflang(), $this->locales->route('home', [], $language->code)];
        }

        return hash('xxh128', serialize([
            $modified->getTimestamp(),
            url('/'),
            $languages,
            Arr::only($this->settings->stored(), self::SETTINGS),
            config('hata.features'),
            $this->themes->current()?->key,
            $this->themeHasHome(),
            [realpath(base_path()), $this->writtenAt(app()->getCachedConfigPath()), $this->writtenAt(app()->getCachedRoutesPath())],
            $this->types->active() === [] ? null : (array) DB::table('entries')->selectRaw('count(*) as records, max(id) as newest')->first(),
            $sources,
        ]));
    }

    private function writtenAt(string $path): ?int
    {
        return is_file($path) ? (int) filemtime($path) : null;
    }

    /**
     * The latest of the moments, read as UTC when stored as text (a column's value); nulls skipped, null when none is
     * left.
     *
     * @param  iterable<mixed>  $moments
     */
    public static function latest(iterable $moments): ?CarbonImmutable
    {
        $latest = null;

        foreach ($moments as $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $moment = $value instanceof \DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value, 'UTC');
            $latest = $latest === null || $moment->gt($latest) ? $moment : $latest;
        }

        return $latest;
    }

    /**
     * The XML, chunk by chunk: the homes first, then each public source's lines in the sources' order.
     *
     * @return Generator<int, string>
     */
    public function lines(): Generator
    {
        yield '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        yield '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        $active = $this->locales->activeCodes();

        yield from $this->homes($active);

        foreach ($this->sources->all() as $source) {
            yield from $source->sitemap($active);
        }

        yield '</urlset>'."\n";
    }

    /**
     * Every active language's home, with the others as alternates; none while there is no home record in any language
     * (the Hata introduction is not indexed), unless the stored theme has its own home view (no query: the theme comes
     * with the stored settings, and one file check finds its view). The home records come by one query without their
     * bodies (`HomePage::all()`, none without the home type). A home's `lastmod` is its record's `updated_at` where it
     * is public, else the latest public content record of its language: one query (ResourceSource::newestPerType()),
     * made only for such a home.
     *
     * @param  list<string>  $active
     * @return Generator<int, string>
     */
    private function homes(array $active): Generator
    {
        $records = $this->home->all()->keyBy('locale');

        if ($records->isEmpty() && ! $this->themeHasHome()) {
            return;
        }

        $alternates = [];

        foreach ($this->locales->active() as $language) {
            $alternates[$language->hreflang()] = $this->locales->route('home', [], $language->code);
        }

        $newest = null;

        foreach ($this->locales->active() as $language) {
            $record = $records->get($language->code);

            if ($record?->isPublic()) {
                $latest = $record->updated_at;
            } else {
                $newest ??= $this->contentNewest($active);
                $moments = array_column($newest, $language->code);
                $latest = $moments === [] ? null : collect($moments)->sortDesc()->first();
            }

            yield self::url($this->locales->route('home', [], $language->code), $latest, count($alternates) > 1 ? $alternates : []);
        }
    }

    private function themeHasHome(): bool
    {
        $theme = $this->themes->current();

        return $theme !== null && $this->views->hasHome($theme);
    }

    /**
     * @param  list<string>  $active
     * @return array<string, array<string, CarbonImmutable>> type => locale => moment
     */
    private function contentNewest(array $active): array
    {
        $source = $this->sources->find(ResourceSource::KEY);

        return $source instanceof ResourceSource ? $source->newestPerType($active) : [];
    }

    /**
     * One `<url>` line, for the sources' sitemap().
     *
     * @param  array<string, string>  $alternates  hreflang => address
     */
    public static function url(string $address, ?\DateTimeInterface $modified, array $alternates): string
    {
        $xml = '<url><loc>'.self::escape($address).'</loc>';

        if ($modified !== null) {
            $xml .= '<lastmod>'.CarbonImmutable::instance($modified)->utc()->toAtomString().'</lastmod>';
        }

        foreach ($alternates as $hreflang => $href) {
            $xml .= '<xhtml:link rel="alternate" hreflang="'.self::escape((string) $hreflang).'" href="'.self::escape($href).'"/>';
        }

        return $xml.'</url>'."\n";
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
