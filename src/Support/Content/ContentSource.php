<?php

namespace Hata\Support\Content;

use Carbon\CarbonImmutable;
use Generator;
use Hata\Blocks\BlockContext;
use Hata\Content\ContentType;
use Hata\Content\Types\PagesType;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Models\EntryRedirect;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicPage;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Seo\SiteName;
use Hata\Themes\ThemeViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * The content records as a public source (`content`, Hata's first): the bases of the routable types in each language
 * (a type without a base claims the root), records by their path, the old paths in `entry_redirects`, a type's list
 * at its bare base, a taxonomy's terms, and their sitemap lines.
 *
 * The bases come from code (the registered types), so the route is a single cacheable wildcard. A first segment
 * equal to a type's base in that language means a record of that type; anything else is a page by its full path.
 * On a miss the old paths in `entry_redirects` are looked up. The lookup needs no viewer and runs before the session
 * (LookUpContent); a record that is not public is then shown only to a viewer who may edit its type (resolve()).
 *
 * Kept for the whole process: the registry, the languages and the request-scoped services are resolved per call.
 */
class ContentSource extends PublicSource
{
    public const string KEY = 'content';

    public function __construct()
    {
        parent::__construct(self::KEY);
    }

    /**
     * The types' bases are checked as each type registers (ContentTypes::register()).
     */
    public function checksOwnBases(): bool
    {
        return true;
    }

    /**
     * A user who may edit some routable type, which is what previewing its records asks.
     */
    public function maySomePreview(HataUser $user): bool
    {
        return array_any($this->types()->routable(), fn (ContentType $type): bool => $user->can($type->permission('edit')));
    }

    /**
     * The bases of every registered routable type in the language, switched on or off (a type that is off keeps its
     * base: its addresses stay content's, and lookup() leaves them to the types at the root, as before), with `''`
     * when a type sits at the root.
     */
    public function bases(string $locale): array
    {
        $bases = [];

        foreach ($this->types()->registeredRoutable() as $type) {
            $bases[trim((string) $type->base($locale), '/')] = true;
        }

        return array_map(strval(...), array_keys($bases));
    }

    /**
     * The type that holds the base in the language: the first registered routable one.
     */
    public function baseOwner(string $base, string $locale): string
    {
        foreach ($this->types()->registeredRoutable() as $type) {
            if (trim((string) $type->base($locale), '/') === $base) {
                return $type->key();
            }
        }

        return $this->key;
    }

    /**
     * Whether a record of a type at the root in the language holds the path, trashed or not (a trashed page may come
     * back), or an old path of one leads from it (the pages answer before the resources at the root, so their redirect
     * would hide a record there). Every registered routable type at the root counts, switched on or off. One query for
     * a record, two on a miss; none when no type is at the root in the language.
     */
    public function holds(string $locale, string $path): bool
    {
        $types = [];

        foreach ($this->types()->registeredRoutable() as $type) {
            if (trim((string) $type->base($locale), '/') === '') {
                $types[] = $type->key();
            }
        }

        if ($types === []) {
            return false;
        }

        return Entry::withTrashed()->whereIn('type', $types)->where('locale', $locale)->where('path', $path)->exists()
            || EntryRedirect::query()->whereIn('type', $types)->where('locale', $locale)->where('path', $path)->exists();
    }

    /**
     * What the address holds, whoever asks: the record at the path in any status (trashed ones left out), else the
     * live record an old path points to. Needs no session or user, so it runs before the session starts
     * (LookUpContent) and a miss costs nothing more. One query for a record, two for a redirect or a miss; none for
     * an address that cannot be content and for a type's bare base (its list).
     */
    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        $path = $base === '' ? $rest : ($rest === '' ? $base : $base.'/'.$rest);

        [$types, $recordPath] = $this->candidates($locale, $path);

        if ($types === []) {
            return null;
        }

        if ($recordPath === '') {
            // A bare base is the list of the type's records; a taxonomy has none (its terms are the lists).
            $type = $this->types()->get($types[0]);

            return $type->isTaxonomy() ? null : new PublicLookup($this, null, redirect: false, list: $type);
        }

        $entry = $this->first($types, Entry::query()->where('locale', $locale)->where('path', $recordPath));

        if ($entry !== null) {
            return new PublicLookup($this, $entry, redirect: false);
        }

        $target = $this->first($types, Entry::query()->whereIn('id', EntryRedirect::query()
            ->select('entry_id')
            ->whereIn('type', $types)
            ->where('locale', $locale)
            ->where('path', $recordPath)));

        return $target === null ? null : new PublicLookup($this, $target, redirect: true);
    }

    /**
     * What the viewer gets at the address: the record (a preview when it is not public, or in a language that is
     * switched off, and the viewer may edit its type), the address a redirect leads to (only to a record the viewer may see), or null. Then one query for the
     * record's translations (the public ones, or all of them for a viewer who may edit the type; none on a
     * one-language site) and one for its image when it has one and its type shows images.
     */
    public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch
    {
        if ($lookup->list instanceof ContentType) {
            return PublicMatch::list($this, $lookup->list);
        }

        $entry = $lookup->record;

        if (! $entry instanceof Entry) {
            return null;
        }

        $allowed = null;
        // asked at most once: by the gate for a hidden record or a language that is off, and for the translations
        $mayPreview = function () use (&$allowed, $entry, $viewer): bool {
            return $allowed ??= $this->mayPreview($entry, $viewer);
        };

        // In a language that is switched off every page is a preview, for those who may preview its type only.
        $match = $this->admit($lookup, $mayPreview, previewOnly: ! $this->locales()->isActive($locale));

        if ($match?->record === null) {
            return $match;
        }

        $activeLocales = $this->locales()->activeCodes();

        if (count($activeLocales) === 1) {
            // One language: no hreflang and no switcher, so no translations to look up.
            $entry->setRelation('groupRecords', new Collection);
        } else {
            // A viewer who may edit the type gets the drafts and scheduled translations too (they open as previews),
            // so the switcher leads an editor from one language of a page to the other before it is published.
            $withHidden = $mayPreview();

            $entry->load(['groupRecords' => fn (HasMany $query) => $query
                ->select(['id', 'entry_group_id', 'type', 'locale', 'path'])
                ->when(! $withHidden, fn ($query) => $query->public())
                ->whereIn('locale', $activeLocales),
            ]);
        }

        $entry->loadPublicImage();

        return $match;
    }

    /**
     * A type's list, or a record (a preview in a language that is switched off, as resolve() decided), and the chosen
     * home page lives at its language's home. The scoped services (PageMeta, HomePage,
     * EntryPage) are resolved per call, never held.
     */
    public function respond(PublicMatch $match, Request $request): Response|RedirectResponse
    {
        if ($match->list instanceof ContentType) {
            return $this->listOf($match->list);
        }

        $entry = $match->record;

        if (! $entry instanceof Entry) {
            throw new LogicException('The content source answers its own lists and entries only.');
        }

        $locales = $this->locales();
        // resolve() let a page of a language that is switched off through only as a preview, for those who may
        // preview its type (PublicSource::admit()); the page says why
        $languageOff = ! $locales->isActive($locales->current()->code);
        $preview = $match->preview;

        $locales->useAlternates($this->alternates($entry));

        // The chosen page lives at its language's home; only the record itself (a preview stays openable for editors).
        if (! $preview && app(HomePage::class)->includes($entry)) {
            return redirect($locales->route('home', [], $entry->locale), 301)->header('Cache-Control', 'no-cache');
        }

        return app(EntryPage::class)->response($entry, $request->user(), $preview, $languageOff);
    }

    /**
     * The public records, the types' lists and the taxonomies' terms, in that order (the homes come first, from
     * Sitemap::lines()).
     */
    public function sitemap(array $activeLocales): Generator
    {
        $activeTypes = $this->sitemapTypes();

        yield from $this->records($activeTypes, $activeLocales);
        yield from $this->lists($activeTypes, $this->newestPerType($activeLocales));
        yield from $this->terms($activeTypes, $activeLocales);
    }

    /**
     * The latest `updated_at` or `published_at` of the public records, per type and language, in one query: the
     * `lastmod` of the types' lists, and of a home whose page is not public (Sitemap::homes()).
     *
     * @param  list<string>  $locales
     * @return array<string, array<string, CarbonImmutable>> type => locale => moment
     */
    public function newestPerType(array $locales): array
    {
        $rows = Entry::query()
            ->public()
            ->whereIn('type', array_keys($this->sitemapTypes()))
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
        return array_filter($this->types()->active(), fn (ContentType $type): bool => $type->routable() && ! $type->isTaxonomy());
    }

    /**
     * The types an address may belong to and the record's path within them: the type whose base in this language
     * is the first segment (a bare base leaves an empty path: the type's list, built later), else every type that
     * sits at the root with the full path.
     *
     * @return array{0: list<string>, 1: string}
     */
    private function candidates(string $locale, string $path): array
    {
        $segments = explode('/', $path, 2);
        $atRoot = [];

        // Only the types that are switched on and routable: a type that is off, or a block type, has no public
        // addresses.
        foreach ($this->types()->routable() as $type) {
            $base = trim((string) $type->base($locale), '/');

            if ($base === '') {
                $atRoot[] = $type->key();
            } elseif ($base === $segments[0]) {
                return [[$type->key()], $segments[1] ?? ''];
            }
        }

        return [$atRoot, $path];
    }

    /**
     * The record of the earliest registered type among those that match: types at the root share the address
     * space, and each may hold the path once.
     *
     * @param  list<string>  $types
     * @param  Builder<Entry>  $query
     */
    private function first(array $types, Builder $query): ?Entry
    {
        /** @var Collection<int, Entry> $found */
        $found = $query->whereIn('type', $types)->get();

        return $found->sortBy(fn (Entry $entry): int|false => array_search($entry->type, $types, true))->first();
    }

    private function mayPreview(Entry $entry, ?HataUser $viewer): bool
    {
        return $viewer !== null && Gate::forUser($viewer)->allows('preview', $entry);
    }

    /**
     * The list of a type's public records in the current language, newest first, a page at a time. Two queries, a
     * third for the rows' images.
     */
    private function listOf(ContentType $type): Response
    {
        $locales = $this->locales();
        $locale = $locales->current()->code;
        $alternates = [];

        foreach ($locales->active() as $language) {
            $base = trim((string) $type->base($language->code), '/');

            // A language where the type sits at the root has no list address.
            if ($base !== '') {
                $alternates[$language->code] = $locales->route('content', ['path' => $base], $language->code);
            }
        }

        $locales->useAlternates($alternates);

        $records = app(EntryPage::class)->page(Entry::query()->ofType($type->key())->where('locale', $locale));
        $url = $locales->route('content', ['path' => trim((string) $type->base($locale), '/')], $locale);

        app(PageMeta::class)
            ->setTitle($type->pluralModelLabel().' - '.SiteName::for($locale))
            ->setOgTitle($type->pluralModelLabel())
            ->setCanonical(EntryPage::withPage($url, $records->currentPage()));

        // resolved here, not held: BlockContext and ThemeViews are scoped to the request
        app(BlockContext::class)->forList($type);
        $views = app(ThemeViews::class);

        return $views->response($views->list($type), 'hata::site.list', app(PublicPage::class)->prepare(self::KEY, 'content.'.$type->key(), null, $type, [
            'type' => $type,
            'records' => $records,
        ]));
    }

    /**
     * The addresses of the record's public translations in the active languages (the record itself included when it
     * is public), in the site's order of languages.
     *
     * @return array<string, string> code => address
     */
    private function alternates(Entry $entry): array
    {
        $byLocale = $entry->groupRecords->keyBy('locale');

        return $this->alternatesIn(fn (string $code): ?string => $byLocale->get($code)?->url());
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
        $homeGroup = app(HomePage::class)->groupId();

        $query = Entry::query()
            ->public()
            ->whereIn('type', array_keys($types))
            ->whereIn('locale', $locales)
            ->when($homeGroup !== null, fn (Builder $query) => $query->where(
                fn (Builder $other) => $other->where('type', '<>', PagesType::KEY)->orWhere('entry_group_id', '<>', $homeGroup),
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
                $base = trim((string) $type->base($locale), '/');

                if ($base === '') {
                    continue;
                }

                yield Sitemap::url($this->locales()->route('content', ['path' => $base], $locale), $latest, []);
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
        $taxonomies = array_keys(array_filter($this->types()->active(), fn (ContentType $type): bool => $type->routable() && $type->isTaxonomy()));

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
        $alternates = [];

        if (count($group) > 1) {
            foreach ($group as $entry) {
                $alternates[$this->locales()->language($entry->locale)->hreflang()] = $entry->url();
            }
        }

        foreach ($group as $entry) {
            yield Sitemap::url($entry->url(), $entry->updated_at, $alternates);
        }
    }

    private function types(): ContentTypes
    {
        return app(ContentTypes::class);
    }

    private function locales(): ContentLocales
    {
        return app(ContentLocales::class);
    }
}
