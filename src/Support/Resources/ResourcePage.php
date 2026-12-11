<?php

namespace Hata\Support\Resources;

use Carbon\CarbonInterface;
use Hata\Contracts\HataUser;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\DisplayFields;
use Hata\Support\Content\EntryPage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PreviewNote;
use Hata\Support\PublicSite\PublicPage;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Features\SupportPageComponents\PageComponentConfig;
use Livewire\Features\SupportPageComponents\SupportPageComponents;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page of a resource's record and of its list at the bare base, the counterpart of content's `EntryPage`:
 * fills the head's `PageMeta`, gathers what the view prints and renders the view `ThemeViews` chooses (the theme's,
 * else `site.resource` or `site.resource-list`), or hands the page to the resource's own (`getPublicPages()`).
 *
 * A record's page runs a fixed number of queries, whatever the depth of its tree: its ancestors (one per resource of
 * its chain that may hold them, usually one), its children (a tree only), the records filed under it a page at a time
 * (with their count), the fields' relations (one per relationship field made public) and the pictures of all of them
 * (one). The list runs its page, its count and its pictures. The resource's and the modules' hooks cost what they run.
 */
class ResourcePage
{
    public function __construct(
        private readonly Resources $resources,
        private readonly ResourcePaths $paths,
        private readonly DisplayFields $displayFields,
        private readonly ResourceImages $images,
    ) {}

    /**
     * The page of a record, a preview (no index, never cached) when `$preview`; `$languageOff` when its language is
     * switched off. The alternates are whatever `ContentLocales` holds: the caller sets them first.
     */
    public function show(ResourceRecord $match, bool $preview, bool $languageOff, ?HataUser $viewer): Response
    {
        $resource = $match->resource;
        $record = $match->model;
        $address = $this->resources->address($resource) ?? throw new LogicException("The resource [{$resource->key()}] has no public pages.");
        $locale = $this->locales()->current()->code;
        $title = $resource->getRecordTitle($record);
        $replaced = $resource->getPublicPages()['show'] ?? null;

        // resolved here, not held: PageMeta is scoped to the request and this object may outlive it
        $meta = app(PageMeta::class)
            ->setTitle($title.' - '.config('app.name'))
            ->setOgTitle($title)
            ->setDescription($this->description($address, $record))
            ->setNoindex($preview);

        if ($replaced !== null) {
            $meta->setCanonical($match->publicUrl($locale));
            $parameters = ['record' => $record, 'resource' => $resource, 'locale' => $locale, 'preview' => $preview];
            app(PublicPage::class)->replaced(ResourceSource::KEY, $resource->target(), $match, null, $parameters);

            $response = $this->replaced($replaced, $parameters);

            return $preview ? tap($response, fn (Response $response) => $response->headers->set('Cache-Control', 'no-store')) : $response;
        }

        $ancestors = $this->ancestors($resource, $address, $record, $locale);
        $children = $address->treeRelation() === null
            ? new Collection
            : $this->ordered($resource, $this->withAddress($resource->getPublicChildrenQuery($record)))->get();
        $recordsQuery = $resource->getPublicRecordsQuery($record);
        $recordsResource = $recordsQuery === null ? null : $this->paths->publicResourceOf($recordsQuery->getModel());
        $records = $recordsQuery === null ? null : $this->page($recordsResource ?? $resource, $recordsQuery);

        $this->images->load([[$resource, [$record, ...$children]], [$recordsResource, $records?->items() ?? []]]);
        $image = $record->getRelation(ResourceImages::RELATION);

        $meta->setCanonical(EntryPage::withPage($match->publicUrl($locale), $records?->currentPage() ?? 1))
            ->setImage($image);

        $data = [
            'record' => $record,
            'resource' => $resource,
            'fields' => $this->displayFields->forForm(ResourceForm::for($resource), $record, $address->publicFields()),
            'breadcrumbs' => [...$this->trail($resource, $locale, $ancestors), ['label' => $title, 'url' => null]],
            'ancestors' => $ancestors,
            'children' => $children,
            'records' => $records,
            'recordsResource' => $recordsResource,
            'image' => $image,
            'preview' => $preview,
            'languageOff' => $languageOff,
            'previewNote' => $this->previewNote($resource, $record, $preview, $languageOff),
            'editUrl' => $this->editUrl($resource, $record, $viewer),
        ];

        $resource->publicMeta($record, $meta);
        $data = app(PublicPage::class)->prepare(ResourceSource::KEY, $resource->target(), $match, null, $data, $resource->publicViewData($record));
        $views = app(ThemeViews::class);
        $response = $views->response($views->resource($resource, $record), 'hata::site.resource', $data);

        return $preview ? $response->header('Cache-Control', 'no-store') : $response;
    }

    /**
     * The list at a resource's bare base in the current language: its top records (`getPublicListQuery()`), a page at
     * a time. The alternates are the caller's.
     */
    public function list(Resource $resource): Response
    {
        $locale = $this->locales()->current()->code;
        $url = $this->listUrl($resource, $locale);
        $label = $resource->pluralModelLabel();
        $replaced = $resource->getPublicPages()['list'] ?? null;

        $meta = app(PageMeta::class)
            ->setTitle($label.' - '.config('app.name'))
            ->setOgTitle($label)
            ->setCanonical($url);

        if ($replaced !== null) {
            $parameters = ['resource' => $resource, 'locale' => $locale];
            app(PublicPage::class)->replaced(ResourceSource::KEY, $resource->target(), null, $resource, $parameters);

            return $this->replaced($replaced, $parameters);
        }

        $records = $this->page($resource, $resource->getPublicListQuery());
        $this->images->load([[$resource, $records->items()]]);
        $meta->setCanonical(EntryPage::withPage((string) $url, $records->currentPage()));

        $data = app(PublicPage::class)->prepare(ResourceSource::KEY, $resource->target(), null, $resource, [
            'resource' => $resource,
            'records' => $records,
        ], $resource->publicListViewData());
        $views = app(ThemeViews::class);

        return $views->response($views->resourceList($resource), 'hata::site.resource-list', $data);
    }

    /**
     * The address of the list of the base the resource's records sit at, in the language; null without a base there.
     */
    public function listUrl(Resource $resource, string $locale): ?string
    {
        $base = $this->resources->address($this->resources->baseOwner($resource))?->baseFor($locale);

        return $base === null ? null : $this->locales()->route('content', ['path' => $base], $locale);
    }

    /**
     * A page of a list's records in the current language, those with an address, in the resource's `defaultSort()`
     * (its key breaking ties): one query for the rows and one for the count.
     *
     * @param  Builder<Model>  $query
     * @return LengthAwarePaginator<int, Model>
     */
    private function page(Resource $resource, Builder $query): LengthAwarePaginator
    {
        $model = $query->getModel();

        return $this->ordered($resource, $query)
            ->when($resource->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $this->locales()->current()->code))
            ->tap(fn (Builder $query) => $this->withAddress($query))
            ->paginate($resource->publicPerPage())
            ->withQueryString();
    }

    /**
     * Only the records with an address (a row written before its path, by an import or an `insert()`, has none).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function withAddress(Builder $query): Builder
    {
        return $query->whereNotNull($query->getModel()->qualifyColumn('path'));
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function ordered(Resource $resource, Builder $query): Builder
    {
        $model = $query->getModel();
        [$column, $direction] = $resource->defaultSort();

        $query->orderBy(str_contains($column, '.') ? $column : $model->qualifyColumn($column), $direction);

        return $column === $model->getKeyName() ? $query : $query->orderBy($model->getQualifiedKeyName());
    }

    /**
     * The public records above the record in its address, root first: the records at the prefixes of its path, in
     * the resources that may hold them (its own when it is a tree, and each resource it sits under), one query each.
     * None for a record at the top.
     *
     * @return Collection<int, Model>
     */
    private function ancestors(Resource $resource, PublicAddress $address, Model $record, string $locale): Collection
    {
        $segments = explode('/', (string) $record->getAttribute('path'));
        $prefixes = [];

        for ($i = 1; $i < count($segments); $i++) {
            $prefixes[] = implode('/', array_slice($segments, 0, $i));
        }

        $ancestors = new Collection;

        if ($prefixes === []) {
            return $ancestors;
        }

        $holders = $address->treeRelation() === null ? [] : [$resource];

        $parent = $this->resources->byClass((string) $address->parentResource());

        while ($parent !== null) {
            $holders[] = $parent;
            $parent = $this->resources->byClass((string) $this->resources->address($parent)?->parentResource());
        }

        foreach ($holders as $holder) {
            $model = $holder->newModel();

            // concat, not merge: Eloquent's merge keys by id, and two tables may share one
            $ancestors = $ancestors->concat($holder->getPublicEloquentQuery()
                ->when($holder->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
                ->whereIn($model->qualifyColumn('path'), $prefixes)
                ->get());
        }

        return $ancestors->sortBy(fn (Model $ancestor): int => substr_count((string) $ancestor->getAttribute('path'), '/'))->values();
    }

    /**
     * The trail above a record: its base's list, then its ancestors, each with its address.
     *
     * @param  Collection<int, Model>  $ancestors
     * @return list<array{label: string, url: string|null}>
     */
    private function trail(Resource $resource, string $locale, Collection $ancestors): array
    {
        $owner = $this->resources->baseOwner($resource);
        $trail = [['label' => $owner->pluralModelLabel(), 'url' => $this->listUrl($resource, $locale)]];

        foreach ($ancestors as $ancestor) {
            $holder = $this->paths->publicResourceOf($ancestor) ?? $owner;
            $trail[] = ['label' => $holder->getRecordTitle($ancestor), 'url' => $this->resources->urlOf($holder, $ancestor, $locale)];
        }

        return $trail;
    }

    /**
     * The text the head describes the record with: its description column, cut down by the head.
     */
    private function description(PublicAddress $address, Model $record): ?string
    {
        $column = $address->descriptionColumn();
        $text = $column === null ? null : $record->getAttribute($column);

        return is_string($text) ? $text : null;
    }

    /**
     * The words of the preview strip: a `Publishable` record's state and moment, else a record that is published.
     */
    private function previewNote(Resource $resource, Model $record, bool $preview, bool $languageOff): ?string
    {
        $publishable = $resource->publishes() && method_exists($record, 'state');
        $moment = $record->getAttribute('published_at');

        return PreviewNote::for(
            $preview,
            $languageOff,
            $publishable ? $record->state() : null,
            $publishable && $moment instanceof CarbonInterface ? $moment : null,
        );
    }

    /**
     * The record's edit page in the admin, for a viewer who may edit it; null otherwise.
     */
    private function editUrl(Resource $resource, Model $record, ?HataUser $viewer): ?string
    {
        if ($viewer === null || ! $resource->allows('edit', $viewer, $record)) {
            return null;
        }

        $replaced = "admin.resources.pages.{$resource->key()}.edit";

        return match (true) {
            Route::has($replaced) => route($replaced, ['record' => $record->getKey()]),
            Route::has('admin.resources.edit') => route('admin.resources.edit', ['resource' => $resource->key(), 'record' => $record->getKey()]),
            default => null,
        };
    }

    /**
     * The page of a resource's own (`getPublicPages()`): an invokable class called through the container with the
     * named arguments, or a full-page Livewire component mounted with them, in its layout.
     *
     * @param  class-string  $class
     * @param  array<string, mixed>  $parameters
     */
    private function replaced(string $class, array $parameters): Response
    {
        if (is_subclass_of($class, Component::class)) {
            $html = null;

            $layout = SupportPageComponents::interceptTheRenderOfTheComponentAndRetreiveTheLayoutConfiguration(function () use (&$html, $class, $parameters): void {
                $html = app('livewire')->mount($class, $parameters);
            }) ?: new PageComponentConfig;

            $layout->normalizeViewNameAndParamsForBladeComponents();
            $response = response(SupportPageComponents::renderContentsIntoLayout($html, $layout));

            if (is_callable($layout->response)) {
                call_user_func($layout->response, $response);
            }

            return $response;
        }

        return Router::toResponse(request(), app()->call($class.'@__invoke', $parameters));
    }

    private function locales(): ContentLocales
    {
        return app(ContentLocales::class);
    }
}
