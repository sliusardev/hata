<?php

namespace Hata\Support\Content;

use Carbon\CarbonImmutable;
use Generator;
use Hata\Content\ContentType;
use Hata\Content\Types\PagesType;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\Sitemap;
use Illuminate\Database\Eloquent\Builder;

/**
 * Content's lines of `/sitemap.xml`, which the `resources` public source writes first (`ResourceSource::sitemap()`):
 * the public records of the switched-on types (a group's translations together, as each other's alternates; the
 * chosen home page's left out: the homes come first, from `Sitemap::lines()`), each type's list where it has one and a
 * public record, and the terms of the switched-on taxonomies with a public record filed under them. Resolve it per
 * call: it reads the request-scoped `HomePage`.
 */
class ContentSitemap
{
    public function __construct(
        private readonly ContentTypes $types,
        private readonly ContentLocales $locales,
    ) {}

    /**
     * The records, the lists and the terms, in that order: one streamed query for the records, one for the lists'
     * `lastmod` (newestPerType()), one streamed query for the terms (none without a taxonomy that is on), and one for
     * the home page's group when a page is chosen.
     *
     * @param  list<string>  $activeLocales
     * @return Generator<int, string>
     */
    public function lines(array $activeLocales): Generator
    {
        $activeTypes = $this->sitemapTypes();

        if ($activeTypes === []) {
            return;
        }

        yield from $this->records($activeTypes, $activeLocales);
        yield from $this->lists($activeTypes, $this->newestPerType($activeLocales));
        yield from $this->terms($activeTypes, $activeLocales);
    }

    /**
     * The latest `updated_at` or `published_at` of the public records, per type and language, in one query (none on
     * a site without a type in the sitemap): the `lastmod` of the types' lists, and of a home whose page is not public
     * (`Sitemap::homes()`).
     *
     * @param  list<string>  $locales
     * @return array<string, array<string, CarbonImmutable>> type => locale => moment
     */
    public function newestPerType(array $locales): array
    {
        $types = array_keys($this->sitemapTypes());

        if ($types === []) {
            return [];
        }

        $rows = Entry::query()
            ->public()
            ->whereIn('type', $types)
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
     * The active types whose records the sitemap lists (routable, not taxonomies: their terms come apart).
     *
     * @return array<string, ContentType>
     */
    private function sitemapTypes(): array
    {
        return array_filter($this->types->active(), fn (ContentType $type): bool => $type->routable() && ! $type->isTaxonomy());
    }

    /**
     * The public records of the active types, except the chosen home page's, a group's translations together.
     *
     * @param  array<string, ContentType>  $types
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function records(array $types, array $locales): Generator
    {
        // resolved here, not held: HomePage is scoped to the request
        $home = app(HomePage::class);
        $homeGroup = $home->groupId();
        // the chosen page is left out only where Hata's home stands for it: where the site's own `/` route holds the
        // language's home, the page keeps its own address (no 301) and its line
        $homeLocales = array_values(array_filter($locales, $home->isHatasIn(...)));

        $query = Entry::query()
            ->public()
            ->whereIn('type', array_keys($types))
            ->whereIn('locale', $locales)
            ->when($homeGroup !== null && $homeLocales !== [], fn (Builder $query) => $query->where(
                fn (Builder $other) => $other->where('type', '<>', PagesType::KEY)
                    ->orWhere('entry_group_id', '<>', $homeGroup)
                    ->when($homeLocales !== $locales, fn (Builder $kept) => $kept->orWhereNotIn('locale', $homeLocales)),
            ))
            ->select(['id', 'entry_group_id', 'type', 'locale', 'path', 'updated_at']);

        yield from $this->grouped($query);
    }

    /**
     * The list of a type with a base, when it has a public record in the language.
     *
     * @param  array<string, ContentType>  $types
     * @param  array<string, array<string, CarbonImmutable>>  $newest
     * @return Generator<int, string>
     */
    private function lists(array $types, array $newest): Generator
    {
        foreach ($types as $key => $type) {
            foreach ($newest[$key] ?? [] as $locale => $latest) {
                $base = $type->publicBase($locale);

                if ($base === null || $base === '') {
                    continue;
                }

                yield Sitemap::url($this->locales->route('content', ['path' => $base], $locale), $latest, []);
            }
        }
    }

    /**
     * The terms of the active taxonomies that have a public record of an active type filed under them.
     *
     * @param  array<string, ContentType>  $types
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function terms(array $types, array $locales): Generator
    {
        $taxonomies = array_keys(array_filter($this->types->active(), fn (ContentType $type): bool => $type->routable() && $type->isTaxonomy()));

        if ($taxonomies === []) {
            return;
        }

        $query = Entry::query()
            ->whereIn('type', $taxonomies)
            ->whereIn('locale', $locales)
            ->whereHas('termRecords', fn (Builder $records) => $records->public()->whereIn('type', array_keys($types)))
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
