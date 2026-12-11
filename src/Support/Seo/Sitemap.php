<?php

namespace Hata\Support\Seo;

use Carbon\CarbonImmutable;
use Generator;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicSources;
use Hata\Themes\Themes;
use Illuminate\Support\Facades\DB;

/**
 * The content of `/sitemap.xml`: every public address of every active language, from every public source
 * (`Hata::publicSources()`), built on request.
 */
class Sitemap
{
    public function __construct(
        private readonly ContentLocales $locales,
        private readonly PublicSources $sources,
    ) {}

    /**
     * The settings whose change changes the sitemap. Others are left out: the media probe rewrites its stored-only
     * settings every 30 minutes to a day.
     */
    public const array SETTINGS = ['home_page', 'content_locales', 'content_default_locale', 'content_prefix_default', 'content_disabled_types', Themes::SETTING];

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

        $latest = null;

        foreach ((array) $row as $value) {
            if ($value === null) {
                continue;
            }

            $moment = CarbonImmutable::parse((string) $value, 'UTC');
            $latest = $latest === null || $moment->gt($latest) ? $moment : $latest;
        }

        foreach ($this->sources->all() as $source) {
            $moment = $source->lastModified();
            $latest = $moment !== null && ($latest === null || $moment->gt($latest)) ? $moment : $latest;
        }

        return $latest;
    }

    /**
     * The XML, chunk by chunk: each public source's lines (content's homes first), in the sources' order.
     *
     * @return Generator<int, string>
     */
    public function lines(): Generator
    {
        yield '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        yield '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";

        $active = $this->locales->activeCodes();

        foreach ($this->sources->all() as $source) {
            yield from $source->sitemap($active);
        }

        yield '</urlset>'."\n";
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
