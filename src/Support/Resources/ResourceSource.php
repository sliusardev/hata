<?php

namespace Hata\Support\Resources;

use Closure;
use Generator;
use Hata\Contracts\HataUser;
use Hata\Models\ResourceRedirect;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use ReflectionMethod;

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
     * Whether a resource class overrides `getPublicEloquentQuery()`, by class.
     *
     * @var array<class-string<\Hata\Resources\Resource>, bool>
     */
    private array $narrows = [];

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
        return array_any($this->resources->publicResources(), fn (Resource $resource): bool => $resource->allows('edit', $user));
    }

    /**
     * The bases of the resources that hold one in the language; a language missing from a base's array has none.
     */
    public function bases(string $locale): array
    {
        return $this->resources->publicBases($locale);
    }

    /**
     * The resource that holds the base, as its target (`resources.<key>`), the owner Resources::register() checks as.
     */
    public function baseOwner(string $base, string $locale): string
    {
        return $this->resources->atBase($base, $locale)?->target() ?? $this->key;
    }

    /**
     * The bare base is the list of its owner; below it, the record at the path of the first resource sharing the base
     * that holds it, else the record an old path points to. Runs before the session, with no viewer.
     */
    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        $owner = $this->resources->atBase($base, $locale);

        if ($owner === null) {
            return null;
        }

        if ($rest === '') {
            return new PublicLookup($this, null, redirect: false, list: $owner);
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
     * The record's page or a base's list, with its alternates for `hreflang` and the switcher. A plain page for now:
     * the record's title (`getRecordTitle()`) under `hata::site.resource`, and the list's label under
     * `hata::site.resource-list`; a preview is never indexed nor cached.
     */
    public function respond(PublicMatch $match, Request $request): Response|RedirectResponse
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
        $title = $record->resource->getRecordTitle($record->model);

        app(PageMeta::class)
            ->setTitle($title.' - '.config('app.name'))
            ->setOgTitle($title)
            ->setCanonical($record->publicUrl($locales->current()->code))
            ->setNoindex($match->preview);

        $response = app(ThemeViews::class)->response('hata::site.resource', 'hata::site.resource', [
            'record' => $record->model,
            'resource' => $record->resource,
            'preview' => $match->preview,
        ]);

        return $match->preview ? $response->header('Cache-Control', 'no-store') : $response;
    }

    /**
     * None yet.
     */
    public function sitemap(array $activeLocales): Generator
    {
        yield from [];
    }

    /**
     * Whether everyone may see the record: published with its date come when the model is `Publishable`, else not
     * trashed; and, when the resource narrows `getPublicEloquentQuery()`, within it (one query, by the key, only for a
     * resource that overrides the hook and a record that passed the rest).
     */
    public function isPublic(Resource $resource, Model $record): bool
    {
        $public = $resource->publishes() && method_exists($record, 'isPublic')
            ? (bool) $record->isPublic()
            : ! (method_exists($record, 'trashed') && $record->trashed());

        return $public && (! $this->narrows($resource) || $resource->getPublicEloquentQuery()->whereKey($record->getKey())->exists());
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
            ->select([$model->getKeyName(), 'locale', 'translation_group', 'path'])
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
        if ($this->narrows($resource)) {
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
     * A base owner's list in the current language, with its bare base in every active language that has one.
     */
    private function listOf(Resource $resource): Response
    {
        $locales = $this->locales();
        $address = $this->resources->address($resource);

        $locales->useAlternates($this->alternatesIn(fn (string $code): ?string => ($base = $address?->baseFor($code)) === null
            ? null
            : $locales->route('content', ['path' => $base], $code)));

        app(PageMeta::class)
            ->setTitle($resource->pluralModelLabel().' - '.config('app.name'))
            ->setOgTitle($resource->pluralModelLabel())
            ->setCanonical($locales->route('content', ['path' => (string) $address?->baseFor($locales->current()->code)]));

        return app(ThemeViews::class)->response('hata::site.resource-list', 'hata::site.resource-list', ['resource' => $resource]);
    }

    /**
     * Whether the resource's addresses have a base in the language (its base owner's).
     */
    private function hasBase(Resource $resource, string $locale): bool
    {
        return $this->resources->address($this->resources->baseOwner($resource))?->baseFor($locale) !== null;
    }

    /**
     * Whether the resource overrides `getPublicEloquentQuery()`, read by reflection once per class.
     */
    private function narrows(Resource $resource): bool
    {
        return $this->narrows[$resource::class] ??= (new ReflectionMethod($resource, 'getPublicEloquentQuery'))->class !== Resource::class;
    }

    private function locales(): ContentLocales
    {
        return app(ContentLocales::class);
    }
}
