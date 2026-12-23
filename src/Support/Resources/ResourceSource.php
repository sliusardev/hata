<?php

namespace Hata\Support\Resources;

use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Hata\Models\ResourceRedirect;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentSitemap;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Seo\Sitemap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use LogicException;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every Hata address as a public source (`resources`, Hata's only one): the records of the resources with public
 * pages, content's types among them (decision 108: a content type is a resource over `entries`). The bases of the
 * resources that hold one (a resource `under()` another shares its parent's), the root (`''`) where some resource sits
 * there, each resource's records by their path, the old paths in `resource_redirects`, and a base owner's list at its
 * bare base (none for a taxonomy: `hasPublicList()`). A content type that is switched off keeps its base, and its
 * addresses fall to the resources at the root (as content's did); its records have no public address.
 *
 * The bases come from code (`Resources`, in memory), so an address whose first segment is no resource's base costs no
 * query here. At a base: one query per resource sharing it, in the order a parent comes first (one query for a record
 * of the base's owner, two for one of the resource under it), then on a miss the old paths (redirectAt()). At the
 * root: one query per table of the resources there (a content site with its pages alone: one), then on a miss the old
 * paths. The record is found whatever its status (drafts and scheduled ones too; trashed ones are left out by
 * `SoftDeletes`' own scope); whether it is public is decided at once (isPublic()), so LookUpContent answers a guest
 * before the session. A record that is not public is then shown only to a viewer who may edit its resource
 * (`<key>.edit`), as a preview; in a content language that is switched off every record is such a preview.
 *
 * Holds the registry (a singleton, like this source); the request-scoped services are resolved per call.
 */
class ResourceSource extends PublicSource
{
    public const string KEY = 'resources';

    /**
     * The records the sitemap reads per query.
     */
    public const int SITEMAP_CHUNK = 500;

    /**
     * Whether a resource class overrides `getPublicEloquentQuery()`, by class.
     *
     * @var array<class-string<\Hata\Resources\Resource>, bool>
     */
    private static array $narrows = [];

    public function __construct(private readonly Resources $resources)
    {
        parent::__construct(self::KEY);
    }

    /**
     * The public resources' bases are checked as each registers (Resources::register()).
     */
    public function checksOwnBases(): bool
    {
        return true;
    }

    /**
     * A user who may edit some public resource, which is what previewing its records asks.
     */
    public function maySomePreview(HataUser $user): bool
    {
        return array_any($this->served(), fn (Resource $resource): bool => $resource->allows('edit', $user));
    }

    /**
     * The bases of the resources that hold one in the language (a language missing from a base's array has none; a
     * content type that is switched off keeps its own), and the root (`''`) when some resource sits there in the
     * language. In memory.
     */
    public function bases(string $locale): array
    {
        $bases = $this->resources->publicBases($locale);

        return $this->resources->atRoot($locale) === [] ? $bases : [...$bases, ''];
    }

    /**
     * The public resources whose pages are open (`isAvailable()`: a content type switched off is not). In memory.
     *
     * @return list<\Hata\Resources\Resource>
     */
    private function served(): array
    {
        return array_values(array_filter($this->resources->publicResources(), fn (Resource $resource): bool => $resource->isAvailable()));
    }

    /**
     * The resources among `$resources` whose pages are open. In memory.
     *
     * @param  list<\Hata\Resources\Resource>  $resources
     * @return list<\Hata\Resources\Resource>
     */
    private static function open(array $resources): array
    {
        return array_values(array_filter($resources, fn (Resource $resource): bool => $resource->isAvailable()));
    }

    /**
     * Whether a record of a resource at the root holds the path, trashed or not (`ResourcePaths::holdsAtRoot()`): one
     * query per model at the root.
     */
    public function holds(string $locale, string $path): bool
    {
        return app(ResourcePaths::class)->holdsAtRoot($locale, $path);
    }

    /**
     * The resource that holds the base, as its target (`resources.<key>`), the owner Resources::register() checks as.
     */
    public function baseOwner(string $base, string $locale): string
    {
        return $this->resources->atBase($base, $locale)?->target() ?? $this->key;
    }

    /**
     * The bare base is the list of its owner (none when it has no list: `hasPublicList()`); below it, the record at
     * the path of the first resource sharing the base that holds it, else the record an old path points to. At the
     * root, the record at the full path of the first resource at the root that holds it (`lookupAtRoot()`); a base
     * whose owner is switched off (a content type) is no base: the full path is looked up at the root. Runs before the
     * session, with no viewer.
     */
    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        if ($base === '') {
            return $rest === '' ? null : $this->lookupAtRoot($locale, $rest);
        }

        $owner = $this->resources->atBase($base, $locale);

        if ($owner === null) {
            return null;
        }

        if (! $owner->isAvailable()) {
            return $this->lookupAtRoot($locale, $rest === '' ? $base : $base.'/'.$rest);
        }

        if ($rest === '') {
            return $owner->hasPublicList() ? new PublicLookup($this, null, redirect: false, list: $owner) : null;
        }

        $sharing = self::open($this->resources->sharingBase($owner));

        foreach ($sharing as $resource) {
            $model = $resource->newModel();
            $record = ResourcePaths::narrow($model->newQuery(), [$resource])
                ->when($resource->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
                ->where($model->qualifyColumn('path'), $rest)
                ->first();

            if ($record !== null) {
                return new PublicLookup($this, $this->record($resource, $record), redirect: false);
            }
        }

        return $this->redirectAt($sharing, $locale, $rest);
    }

    /**
     * The record at the path of the resources at the root in the language (`Resources::atRoot()`, those switched on),
     * in the order they registered: one query per model (the resources of one table asked together,
     * `ResourcePaths::narrow()`), the first that holds it answering (on a shared table, the earliest registered of
     * those whose records hold it, as `sharedRedirectAt()`); on a miss the old paths across them all
     * (redirectAt()). None when no resource is at the root.
     */
    private function lookupAtRoot(string $locale, string $path): ?PublicLookup
    {
        $owners = self::open($this->resources->atRoot($locale));

        if ($owners === []) {
            return null;
        }

        foreach (ResourcePaths::byModel($owners) as $group) {
            $model = $group[0]->newModel();
            // every row of the group's resources at the path: on a shared table (content's types on `entries`) two
            // root types may each hold it from before the root was one space (`hata:content-check` lists them)
            $found = ResourcePaths::narrow($model->newQuery(), $group)
                ->where($model->qualifyColumn('locale'), $locale)
                ->where($model->qualifyColumn('path'), $path)
                ->get();

            foreach ($group as $resource) {
                $record = $found->first(fn (Model $candidate): bool => $resource->ownsRecord($candidate));

                if ($record instanceof Model) {
                    return new PublicLookup($this, $this->record($resource, $record), redirect: false);
                }
            }
        }

        return $this->redirectAt($owners, $locale, $path);
    }

    /**
     * The list at a bare base; a record (a preview when it is not public, or in a language that is switched off, for
     * a viewer who may edit its resource); the address an old path leads to, only for a record the viewer may see.
     * Then one query for the record's translations (the public ones, or all of them for a viewer who may preview;
     * none for a resource without translations or on a one-language site).
     */
    public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch
    {
        if ($lookup->list instanceof Resource) {
            return PublicMatch::list($this, $lookup->list);
        }

        $record = $lookup->record;

        if (! $record instanceof ResourceRecord) {
            return null;
        }

        $resource = $record->resource;
        $allowed = null;
        // asked at most once: by the gate for a record that is not public, and for the translations
        $mayPreview = function () use (&$allowed, $viewer, $resource, $record): bool {
            return $allowed ??= $viewer !== null && $resource->allows('edit', $viewer, $record->model);
        };
        $match = $this->admit($lookup, $mayPreview, previewOnly: ! $this->locales()->isActive($locale));

        if ($match?->record === null) {
            return $match;
        }

        $this->loadTranslations($record, $mayPreview);

        // a content record's image, which its page, its head and the home's show (one query when it has one)
        if ($record->model instanceof Entry) {
            $record->model->loadPublicImage();
        }

        return $match;
    }

    /**
     * The record's page or a base's list (ResourcePage), with its alternates for `hreflang` and the switcher.
     */
    public function respond(PublicMatch $match, Request $request): Response
    {
        if ($match->list instanceof Resource) {
            return $this->listOf($match->list);
        }

        $record = $match->record;

        if (! $record instanceof ResourceRecord) {
            throw new LogicException('The resources source answers its own lists and records only.');
        }

        $locales = $this->locales();
        $locales->useAlternates($this->alternates($record));

        // resolve() let a record of a language that is switched off through only as a preview (PublicSource::admit())
        $languageOff = ! $locales->isActive($locales->current()->code);
        $viewer = $request->user();

        return app(ResourcePage::class)->show($record, $match->preview, $languageOff, $viewer instanceof HataUser ? $viewer : null);
    }

    /**
     * Content's lines first (`ContentSitemap`: the switched-on types' public records, a group's translations
     * together; their lists; the terms with a public record filed under them), then for
     * each other public resource in the sitemap (`inSitemap()`), in the order they registered: a base owner's list in
     * each active language where it has a base (not the root) and a list (`hasPublicList()`), then every public record
     * with an address in each such language, with its `lastmod` (`updated_at`) and its alternates. Streamed a chunk at
     * a time (`SITEMAP_CHUNK`, by key): one query per chunk, and for a translatable resource on a site with more than
     * one language with a base one more for the chunk's translations. A language where the resource has no base gets
     * neither lines nor alternates.
     */
    public function sitemap(array $activeLocales): Generator
    {
        yield from app(ContentSitemap::class)->lines($activeLocales);

        foreach ($this->served() as $resource) {
            if ($resource instanceof ContentType || ! $resource->inSitemap()) {
                continue;
            }

            $locales = array_values(array_filter($activeLocales, fn (string $code): bool => $this->hasBase($resource, $code)));

            if ($locales === []) {
                continue;
            }

            $listed = array_values(array_filter($locales, fn (string $code): bool => ! $this->resources->isAtRoot($resource, $code)));

            if ($this->resources->baseOwner($resource) === $resource && $resource->hasPublicList() && $listed !== []) {
                yield from $this->sitemapList($resource, $listed);
            }

            yield from $this->sitemapRecords($resource, $locales);
        }
    }

    /**
     * The latest `updated_at` or `published_at` of the public content records, per content type and language, in one
     * query (`ContentSitemap::newestPerType()`): the `lastmod` of a home without a public record (`Sitemap::homes()`).
     *
     * @param  list<string>  $locales
     * @return array<string, array<string, CarbonImmutable>> type => locale => moment
     */
    public function newestPerType(array $locales): array
    {
        return app(ContentSitemap::class)->newestPerType($locales);
    }

    /**
     * The newest `updated_at` (trashed records too: a trash sets it) of each public resource in the sitemap other than
     * content's types (the sitemap's own query reads `entries`), and for one that publishes the latest `published_at`
     * that has come (a scheduled record goes live without a write): one query per table (on the model's connection),
     * asked only for `/sitemap.xml`. A model without `updated_at` adds nothing.
     */
    public function lastModified(): ?CarbonImmutable
    {
        $moments = [];

        foreach ($this->served() as $resource) {
            if ($resource instanceof ContentType) {
                continue;
            }

            $model = $resource->newModel();
            $updated = $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null;

            if (! $resource->inSitemap() || $updated === null) {
                continue;
            }

            // the newest value of a column as a subquery (the maximum, without a raw expression), both in one query
            $newest = fn (string $column) => $model->newQueryWithoutScopes()->toBase()->select($column)->whereNotNull($column)->orderByDesc($column)->limit(1);
            $query = $model->getConnection()->query()->selectSub($newest($updated), 'updated');

            if ($resource->publishes()) {
                $query->selectSub($newest('published_at')->where('published_at', '<=', now()), 'published');
            }

            array_push($moments, ...array_values((array) $query->first()));
        }

        return Sitemap::latest($moments);
    }

    /**
     * What each open resource says of itself in code (its bases, its list, whether it is in the sitemap) and, for one
     * with a table of its own, the number of rows and the newest key: one query per table (`Sitemap::version()` counts
     * content's). Null when a resource's lines may change with nothing here or in lastModified() telling: its public
     * query has conditions of the site's own (`narrows()`), or its model has no `updated_at`.
     */
    public function sitemapVersion(array $activeLocales): ?string
    {
        $parts = [];

        foreach ($this->served() as $resource) {
            $listed = $resource->inSitemap();
            $parts[$resource->key()] = [$listed, $resource->hasPublicList(), array_map(fn (string $code): ?string => $this->resources->baseFor($resource, $code), $activeLocales)];

            if (! $listed) {
                continue;
            }

            if (self::narrows($resource)) {
                return null;
            }

            if ($resource instanceof ContentType) {
                continue;
            }

            $model = $resource->newModel();

            if (! $model->usesTimestamps() || $model->getUpdatedAtColumn() === null) {
                return null;
            }

            $rows = $model->newQueryWithoutScopes()->toBase();
            $parts[$resource->key()][] = [(clone $rows)->count(), $rows->max($model->getKeyName())];
        }

        return hash('xxh128', serialize($parts));
    }

    /**
     * The list at the resource's bare base in each language, the others as its alternates. No query.
     *
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function sitemapList(Resource $resource, array $locales): Generator
    {
        $page = app(ResourcePage::class);
        $urls = [];

        foreach ($locales as $code) {
            $urls[$this->locales()->language($code)->hreflang()] = (string) $page->listUrl($resource, $code);
        }

        foreach ($urls as $url) {
            yield Sitemap::url($url, null, count($urls) > 1 ? $urls : []);
        }
    }

    /**
     * The public records with an address in the languages, a chunk at a time by key: a translatable resource's in
     * their own language with their public translations in those languages as alternates (one query per chunk for
     * them, none with one language), else each record once per language at the same path, the languages alternates
     * of each other.
     *
     * @param  list<string>  $locales
     * @return Generator<int, string>
     */
    private function sitemapRecords(Resource $resource, array $locales): Generator
    {
        $model = $resource->newModel();
        $translatable = $resource->isTranslatable();
        $updated = $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null;
        $group = TranslationGroup::column($model);
        $columns = [$model->getKeyName(), 'path', ...($translatable ? ['locale', $group] : []), ...($updated === null ? [] : [$updated])];

        // paged by key: a site's own order would page wrongly between chunks, and its eager loads are not wanted here
        $query = PublicResourceRecords::withAddress($resource->getPublicEloquentQuery()->reorder()->setEagerLoads([]))
            ->when($translatable, fn (Builder $query) => $query->whereIn($model->qualifyColumn('locale'), $locales))
            ->select(array_map($model->qualifyColumn(...), array_values(array_unique($columns))));

        foreach ($query->lazyById(self::SITEMAP_CHUNK, $model->getQualifiedKeyName(), $model->getKeyName())->chunk(self::SITEMAP_CHUNK) as $chunk) {
            $translations = $translatable && count($locales) > 1 ? $this->chunkTranslations($resource, $chunk->all(), $locales) : [];

            foreach ($chunk as $record) {
                $modified = $updated === null ? null : $record->getAttribute($updated);
                $modified = $modified instanceof \DateTimeInterface ? $modified : null;

                if ($translatable) {
                    $url = $this->resources->urlOf($resource, $record);
                    $alternates = $translations[(string) $record->getAttribute($group)] ?? [];

                    if ($url !== null) {
                        yield Sitemap::url($url, $modified, count($alternates) > 1 ? $alternates : []);
                    }

                    continue;
                }

                $urls = [];

                foreach ($locales as $code) {
                    $urls[$this->locales()->language($code)->hreflang()] = $this->resources->urlOf($resource, $record, $code);
                }

                $urls = array_filter($urls);

                foreach ($urls as $url) {
                    yield Sitemap::url($url, $modified, count($urls) > 1 ? $urls : []);
                }
            }
        }
    }

    /**
     * The public translations with an address of the chunk's records in the languages, as alternates by group:
     * `group => [hreflang => address]`. One query.
     *
     * @param  array<int, Model>  $records
     * @param  list<string>  $locales
     * @return array<string, array<string, string>>
     */
    private function chunkTranslations(Resource $resource, array $records, array $locales): array
    {
        $model = $resource->newModel();
        $column = TranslationGroup::column($model);
        $groups = array_values(array_unique(array_map(fn (Model $record): string => (string) $record->getAttribute($column), $records)));
        $alternates = [];

        $translations = PublicResourceRecords::withAddress($resource->getPublicEloquentQuery()->setEagerLoads([]))
            ->whereIn($model->qualifyColumn($column), $groups)
            ->whereIn($model->qualifyColumn('locale'), $locales)
            ->select(array_map($model->qualifyColumn(...), [$model->getKeyName(), 'locale', $column, 'path']))
            ->get();

        foreach ($translations as $translation) {
            $url = $this->resources->urlOf($resource, $translation);

            if ($url !== null) {
                $alternates[(string) $translation->getAttribute($column)][$this->locales()->language((string) $translation->getAttribute('locale'))->hreflang()] = $url;
            }
        }

        return $alternates;
    }

    /**
     * Whether everyone may see the record: published with its date come when the model is `Publishable`, else not
     * trashed; and, when the resource narrows `getPublicEloquentQuery()`, within it (one query, by the key, only for a
     * resource that overrides the hook and a record that passed the rest).
     */
    public function isPublic(Resource $resource, Model $record): bool
    {
        return self::isPublicByColumns($resource, $record)
            && (! self::narrows($resource) || $resource->getPublicEloquentQuery()->whereKey($record->getKey())->exists());
    }

    /**
     * isPublic() from the record's loaded columns alone, without a narrowed `getPublicEloquentQuery()`: published
     * with its date come when the model is `Publishable`, else not trashed. No query: the admin list's "View on site"
     * decides each row with it.
     */
    public static function isPublicByColumns(Resource $resource, Model $record): bool
    {
        return $resource->publishes() && method_exists($record, 'isPublic')
            ? (bool) $record->isPublic()
            : ! (method_exists($record, 'trashed') && $record->trashed());
    }

    private function record(Resource $resource, Model $model): ResourceRecord
    {
        return new ResourceRecord($resource, $model, $this->isPublic($resource, $model));
    }

    /**
     * The record an old path in the language points to, in the resources sharing the base (the newest redirect when
     * two resources hold the path). A redirect whose record is gone (deleted by the database with a parent, which runs
     * no model event) is deleted and answers nothing; one to a trashed record, or to one a global scope of the site's
     * hides, is kept and answers nothing. Two queries: the redirect, then its record; one when the resources share
     * one table that each narrows (sharedRedirectAt()).
     *
     * @param  list<\Hata\Resources\Resource>  $sharing
     */
    private function redirectAt(array $sharing, string $locale, string $path): ?PublicLookup
    {
        if ($sharing === []) {
            return null;
        }

        if (count(ResourcePaths::byModel($sharing)) === 1 && self::narrowsEach($sharing)) {
            return $this->sharedRedirectAt($sharing, $locale, $path);
        }

        $redirect = ResourceRedirect::query()
            ->whereIn('resource', array_map(fn (Resource $resource): string => $resource->key(), $sharing))
            ->where('locale', $sharing[0]->isTranslatable() ? $locale : null)
            ->where('path', $path)
            ->latest('id')
            ->first();

        $resource = $redirect === null ? null : $this->resources->find($redirect->resource);

        if ($redirect === null || $resource === null) {
            return null;
        }

        $model = $resource->newModel();
        $record = $model->newQuery()->withoutGlobalScope(SoftDeletingScope::class)->find($redirect->record_key);

        if ($record === null) {
            // Hidden by a scope of the site's own (a tenant, "active") or gone: only a row that no longer exists loses
            // its redirect, asked without any scope (one more query, on this rare path only).
            if (! $model->newQueryWithoutScopes()->whereKey($redirect->record_key)->exists()) {
                $redirect->delete();
            }

            return null;
        }

        // A trashed record may come back: its redirect stays and answers nothing.
        if (method_exists($record, 'trashed') && $record->trashed()) {
            return null;
        }

        return new PublicLookup($this, $this->record($resource, $record), redirect: true);
    }

    /**
     * The record an old path points to, for resources of one shared table that each narrows it to its own rows
     * (content's types over `entries`): the record and its redirect in one query (the record's key among the
     * redirects' `record_key`), the record of the earliest resource when several hold the path. Trashed records and
     * those a global scope hides answer nothing; a redirect whose record is gone is left as it is (on a shared table
     * a record is deleted through its model, whose events remove its redirects).
     *
     * @param  non-empty-list<\Hata\Resources\Resource>  $sharing
     */
    private function sharedRedirectAt(array $sharing, string $locale, string $path): ?PublicLookup
    {
        $model = $sharing[0]->newModel();
        $keys = array_map(fn (Resource $resource): string => $resource->key(), $sharing);

        $found = ResourcePaths::narrow($model->newQuery(), $sharing)
            ->whereIn($model->getQualifiedKeyName(), ResourceRedirect::query()
                ->select('record_key')
                ->whereIn('resource', $keys)
                ->where('locale', $sharing[0]->isTranslatable() ? $locale : null)
                ->where('path', $path))
            ->get();

        foreach ($sharing as $resource) {
            $record = $found->first(fn (Model $candidate): bool => $resource->ownsRecord($candidate));

            if ($record instanceof Model) {
                return new PublicLookup($this, $this->record($resource, $record), redirect: true);
            }
        }

        return null;
    }

    /**
     * Whether each resource narrows its table to its own rows (`addressScope()` adds a condition). In memory.
     *
     * @param  non-empty-list<\Hata\Resources\Resource>  $resources
     */
    private static function narrowsEach(array $resources): bool
    {
        return array_all($resources, function (Resource $resource): bool {
            $probe = $resource->newModel()->newQueryWithoutScopes();
            $resource->addressScope($probe);

            return $probe->getQuery()->wheres !== [];
        });
    }

    /**
     * Loads the record's translations in the active languages where the resource has a base (`groupRecords`, only the
     * columns an address needs), the public ones unless the viewer may preview the record. No query for a resource
     * without translations or on a one-language site.
     *
     * @param  Closure(): bool  $mayPreview
     */
    private function loadTranslations(ResourceRecord $record, Closure $mayPreview): void
    {
        $resource = $record->resource;

        if (! $resource->isTranslatable()) {
            return;
        }

        $locales = array_values(array_filter($this->locales()->activeCodes(), fn (string $code): bool => $this->hasBase($resource, $code)));

        if (count($locales) <= 1) {
            // One language with an address (a one-language site, or a base in one language): no alternates to look up.
            $record->model->setRelation('groupRecords', new Collection);

            return;
        }

        $model = $record->model;
        $withHidden = $mayPreview();

        // the columns of an address: the key, the group and the path index's (a shared table's `type` too)
        $columns = array_values(array_unique([$model->getKeyName(), TranslationGroup::column($model), ...$resource->pathIndex()]));

        $model->load(['groupRecords' => fn (Relation $query) => $query
            ->select($columns)
            ->whereIn('locale', $locales)
            ->when(! $withHidden, fn (Builder $query) => $this->publicOnly($resource, $query)),
        ]);
    }

    /**
     * Narrows a query of the resource's records to the public ones: the resource's own public query as a subquery
     * when it overrides the hook, else the `public()` scope of a `Publishable` model (trashed ones are already out).
     *
     * @param  Builder<Model>  $query
     */
    private function publicOnly(Resource $resource, Builder $query): void
    {
        if (self::narrows($resource)) {
            $key = $query->getModel()->getQualifiedKeyName();
            $query->whereIn($key, $resource->getPublicEloquentQuery()->select($key));
        } elseif ($resource->publishes()) {
            $query->scopes(['public']);
        }
    }

    /**
     * The record's address in each active language that has one: its public translations' for a translatable resource
     * (as loaded by resolve()), else the same path under each language's base.
     *
     * @return array<string, string> code => address
     */
    private function alternates(ResourceRecord $record): array
    {
        $resource = $record->resource;

        if (! $resource->isTranslatable()) {
            return $this->alternatesIn(fn (string $code): ?string => $this->resources->urlOf($resource, $record->model, $code));
        }

        /** @var Collection<int, Model> $translations */
        $translations = $record->model->relationLoaded('groupRecords') ? $record->model->getRelation('groupRecords') : new Collection;
        $byLocale = $translations->keyBy('locale');

        return $this->alternatesIn(function (string $code) use ($byLocale, $resource): ?string {
            $translation = $byLocale->get($code);

            return $translation instanceof Model ? $this->resources->urlOf($resource, $translation) : null;
        });
    }

    /**
     * A base owner's list in the current language (ResourcePage), with its bare base in every active language that
     * has one.
     */
    private function listOf(Resource $resource): Response
    {
        $page = app(ResourcePage::class);

        $this->locales()->useAlternates($this->alternatesIn(fn (string $code): ?string => $page->listUrl($resource, $code)));

        return $page->list($resource);
    }

    /**
     * Whether the resource's addresses have a base in the language (its base owner's).
     */
    private function hasBase(Resource $resource, string $locale): bool
    {
        return $this->resources->baseFor($resource, $locale) !== null;
    }

    /**
     * Whether the resource overrides `getPublicEloquentQuery()` (a class fact), read by reflection once per class: a
     * content type's own (its key and `public()`, which the lookup and the columns already decide) is no narrowing,
     * a site type's override is. No query: the admin list's "View on site" asks it per row.
     */
    public static function narrows(Resource $resource): bool
    {
        return self::$narrows[$resource::class] ??= ! in_array((new ReflectionMethod($resource, 'getPublicEloquentQuery'))->class, [Resource::class, ContentType::class], true);
    }

    private function locales(): ContentLocales
    {
        return app(ContentLocales::class);
    }
}
