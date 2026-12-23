<?php

namespace Hata\Support\Content;

use Carbon\CarbonImmutable;
use Generator;
use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\Sitemap;
use Illuminate\Database\Eloquent\Builder;

/**
 * Content's lines of `/sitemap.xml`, which the `resources` public source writes first (`ResourceSource::sitemap()`):
 * the public records of the switched-on routable types in the sitemap (`inSitemap()`; a group's translations together, as each other's alternates;
 * the home page's records are not routable: the homes come first, from `Sitemap::lines()`), each type's list where it
 * has one (`hasPublicList()`) and a public record, and the terms of the switched-on taxonomies in the sitemap with a
 * public record filed under them. Public is what opens: within a type's own `getPublicEloquentQuery()` too.
 */
class ContentSitemap
{
    public function __construct(
        private readonly ContentTypes $types,
        private readonly ContentLocales $locales,
    ) {}

    /**
     * The records, the lists and the terms, in that order: one streamed query for the records, one for the lists'
     * `lastmod` (newestPerType()), one streamed query for the terms (none without a taxonomy that is on).
     *
     * @param  list<string>  $activeLocales
     * @return Generator<int, string>
     */
    public function lines(array $activeLocales): Generator
    {
        $listed = $this->sitemapTypes();

        if ($listed !== []) {
            yield from $this->records($listed, $activeLocales);
            yield from $this->lists($listed, $this->newestPerType($activeLocales));
        }

        yield from $this->terms($activeLocales);
    }

    /**
     * The latest `updated_at` or `published_at` of the public records, per type and language, in one query (none on
     * a site without a type in the sitemap): the `lastmod` of the types' lists, and of a home without a public record
     * (`Sitemap::homes()`).
     *
     * @param  list<string>  $locales
     * @return array<string, array<string, CarbonImmutable>> type => locale => moment
     */
    public function newestPerType(array $locales): array
    {
        $types = $this->sitemapTypes();

        if ($types === []) {
            return [];
        }

        $rows = PublicEntries::ofTypes(Entry::query(), $types)
            ->whereIn('locale', $locales)
            ->selectRaw('type, locale, max(updated_at) as updated, max(published_at) as published')
            ->groupBy('type', 'locale')
            ->toBase()
            ->get();

        $newest = [];

        foreach ($rows as $row) {
            $moments = array_map(fn (string $moment): CarbonImmutable => CarbonImmutable::parse($moment, 'UTC'), array_filter([$row->updated, $row->published]));
            $newest[(string) $row->type][(string) $row->locale] = collect($moments)->sortDesc()->first();
        }

        return $newest;
    }

    /**
     * The active types whose records the sitemap lists (routable, `inSitemap()`, not taxonomies: their terms come apart).
     *
     * @return array<string, ContentType>
     */
    private function sitemapTypes(): array
    {
        return array_filter($this->recordTypes(), fn (ContentType $type): bool => $type->inSitemap());
    }

    /**
     * The active routable types that are not taxonomies: a term's page lists their records, in the sitemap or not.
     *
     * @return array<string, ContentType>
     */
    private function recordTypes(): array
    {
        return array_filter($this->types->active(), fn (ContentType $type): bool => $type->routable() && ! $type->isTaxonomy());
    }

    /**
     * The public records of the active types, a group's translations together.
     *
     * @param  array<string, ContentType>  $types
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function records(array $types, array $locales): Generator
    {
        $query = PublicEntries::ofTypes(Entry::query(), $types)
            ->whereIn('locale', $locales)
            ->select(['id', 'entry_group_id', 'type', 'locale', 'path', 'updated_at']);

        yield from $this->grouped($query);
    }

    /**
     * The list of a type that has one (`listUrl()`), when it has a public record in the language.
     *
     * @param  array<string, ContentType>  $types
     * @param  array<string, array<string, CarbonImmutable>>  $newest
     * @return Generator<int, string>
     */
    private function lists(array $types, array $newest): Generator
    {
        foreach ($types as $key => $type) {
            foreach ($newest[$key] ?? [] as $locale => $latest) {
                $url = $type->listUrl($locale);

                if ($url !== null) {
                    yield Sitemap::url($url, $latest, []);
                }
            }
        }
    }

    /**
     * The terms of the active taxonomies in the sitemap that have a public record of an active type filed under them.
     *
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function terms(array $locales): Generator
    {
        $taxonomies = array_filter($this->types->active(), fn (ContentType $type): bool => $type->routable() && $type->isTaxonomy() && $type->inSitemap());
        $types = $this->recordTypes();

        if ($taxonomies === [] || $types === []) {
            return;
        }

        $query = PublicEntries::ofTypes(Entry::query(), $taxonomies)
            ->whereIn('locale', $locales)
            ->whereHas('termRecords', fn (Builder $records) => PublicEntries::ofTypes($records, $types))
            ->select(['id', 'entry_group_id', 'type', 'locale', 'path', 'updated_at']);

        yield from $this->grouped($query);
    }

    /**
     * Rows read ordered by group and language, a group's rows buffered and written together with each other as
     * alternates.
     *
     * @param  Builder<Entry>  $query
     * @return Generator<int, string>
     */
    private function grouped(Builder $query): Generator
    {
        $group = null;
        $buffer = [];

        foreach ($query->orderBy('entry_group_id')->orderBy('locale')->cursor() as $entry) {
            if ($group !== null && $entry->entry_group_id !== $group) {
                yield from $this->flush($buffer);
                $buffer = [];
            }

            $group = $entry->entry_group_id;
            $buffer[] = $entry;
        }

        yield from $this->flush($buffer);
    }

    /**
     * @param  list<Entry>  $group
     * @return Generator<int, string>
     */
    private function flush(array $group): Generator
    {
        // a record in a language its type's address leaves out has no address (ContentType::publicBase())
        $group = array_values(array_filter($group, fn (Entry $entry): bool => $entry->type()->publicBase($entry->locale) !== null));
        $alternates = [];

        if (count($group) > 1) {
            foreach ($group as $entry) {
                $alternates[$this->locales->language($entry->locale)->hreflang()] = $entry->url();
            }
        }

        foreach ($group as $entry) {
            yield Sitemap::url($entry->url(), $entry->updated_at, $alternates);
        }
    }
}
