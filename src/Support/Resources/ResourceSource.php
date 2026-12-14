<?php

namespace Hata\Support\Resources;

use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Hata\Contracts\HataUser;
use Hata\Models\ResourceRedirect;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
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
 * The records of the resources with public pages as a public source (`resources`, after content's): the bases of the
 * resources that hold one (a resource `under()` another shares its parent's), each resource's records by their path
 * below the base, the old paths in `resource_redirects`, and a base owner's list at its bare base.
 *
 * The bases come from code (`Resources`, in memory), so an address whose first segment is no resource's base costs no
 * query here. At a base: one query per resource sharing it, in the order a parent comes first (one query for a record
 * of the base's owner, two for one of the resource under it), then on a miss one on `resource_redirects` and one for
 * its record. The record is found whatever its status (drafts and scheduled ones too; trashed ones are left out by
 * `SoftDeletes`' own scope), as content's are; whether it is public is decided at once (isPublic()), so LookUpContent
 * answers a guest before the session. A record that is not public is then shown only to a viewer who may edit its
 * resource (`<key>.edit`), as a preview; in a content language that is switched off every record is such a preview.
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
        parent::__construct(self::KEY, order: 10);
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
     * The bases of the resources that hold one in the language (a language missing from a base's array has none), and
     * the root (`''`) when some resource sits there in the language (content's root types too: `holds()` answers for
     * them). Content's own bases are content's source's until Task 3 of 6b.
     */
    public function bases(string $locale): array
    {
        $bases = [];

        foreach ($this->served() as $resource) {
            $base = $this->resources->address($resource)?->baseFor($locale);

            if ($base !== null && $base !== '') {
                $bases[] = $base;
            }
        }

        return $this->resources->atRoot($locale) === [] ? $bases : [...$bases, ''];
    }

    /**
     * The public resources this source answers for: every one but content's types, which content's source
     * (`ContentSource`) still answers until Task 3 of 6b. In memory.
     *
     * @return list<\Hata\Resources\Resource>
     */
    private function served(): array
    {
        return array_values(array_filter($this->resources->publicResources(), fn (Resource $resource): bool => $resource->kind() !== ResourceKind::Content));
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
     * root, the record at the full path of the first resource at the root that holds it (`lookupAtRoot()`). Runs
     * before the session, with no viewer.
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

        if ($rest === '') {
            return $owner->hasPublicList() ? new PublicLookup($this, null, redirect: false, list: $owner) : null;
        }

        $sharing = $this->resources->sharingBase($owner);

        foreach ($sharing as $resource) {
            $model = $resource->newModel();
            $record = $model->newQuery()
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
     * The record at the path of the resources at the root in the language (`Resources::atRoot()`), in the order they
     * registered: one query per model (the resources of one table asked together, `ResourcePaths::narrow()`), the
     * first that holds it answering; on a miss one query on `resource_redirects` across them all, and one for the
     * record an old path points to. None when no resource is at the root.
     */
    private function lookupAtRoot(string $locale, string $path): ?PublicLookup
    {
        // content's root types are answered by content's source until Task 3 of 6b
        $owners = array_values(array_filter($this->resources->atRoot($locale), fn (Resource $owner): bool => $owner->kind() !== ResourceKind::Content));

        if ($owners === []) {
            return null;
        }

        foreach (ResourcePaths::byModel($owners) as $group) {
            $model = $group[0]->newModel();
            $record = ResourcePaths::narrow($model->newQuery(), $group)
                ->where($model->qualifyColumn('locale'), $locale)
                ->where($model->qualifyColumn('path'), $path)
                ->first();
            $resource = $record === null ? null : $this->resources->publicResourceOf($record);

            if ($record !== null && $resource !== null) {
                return new PublicLookup($this, $this->record($resource, $record), redirect: false);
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
     * For each public resource in the sitemap (`inSitemap()`), in the order they registered: a base owner's list in
     * each active language where it has a base (not the root) and a list (`hasPublicList()`), then every public record with an address in each such language, with
     * its `lastmod` (`updated_at`) and its alternates. Streamed a chunk at a time (`SITEMAP_CHUNK`, by key): one query
     * per chunk, and for a translatable resource on a site with more than one language with a base one more for the
     * chunk's translations. A language where the resource has no base gets neither lines nor alternates.
     */
    public function sitemap(array $activeLocales): Generator
    {
        foreach ($this->served() as $resource) {
            if (! $resource->inSitemap()) {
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
     * The newest `updated_at` (trashed records too: a trash sets it) of each public resource in the sitemap, and for
     * one that publishes the latest `published_at` that has come (a scheduled record goes live without a write): one
     * query per table (on the model's connection), asked only for `/sitemap.xml`. A model without `updated_at` adds
     * nothing.
     */
    public function lastModified(): ?CarbonImmutable
    {
        $moments = [];

        foreach ($this->served() as $resource) {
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
     * hides, is kept and answers nothing.
     *
     * @param  list<\Hata\Resources\Resource>  $sharing
     */
    private function redirectAt(array $sharing, string $locale, string $path): ?PublicLookup
    {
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

        $model->load(['groupRecords' => fn (Relation $query) => $query
            ->select([$model->getKeyName(), 'locale', TranslationGroup::column($model), 'path'])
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
     * Whether the resource overrides `getPublicEloquentQuery()` (a class fact), read by reflection once per class. No
     * query: the admin list's "View on site" asks it per row.
     */
    public static function narrows(Resource $resource): bool
    {
        return self::$narrows[$resource::class] ??= (new ReflectionMethod($resource, 'getPublicEloquentQuery'))->class !== Resource::class;
    }

    private function locales(): ContentLocales
    {
        return app(ContentLocales::class);
    }
}
