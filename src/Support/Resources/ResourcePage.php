<?php

namespace Hata\Support\Resources;

use Carbon\CarbonInterface;
use Hata\Blocks\BlockContext;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Gallery;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\DisplayFields;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Media\Pictures;
use Hata\Support\PublicSite\PreviewNote;
use Hata\Support\PublicSite\PublicPage;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\SiteName;
use Hata\Support\Seo\SiteSchema;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Routing\Router;
use Livewire\Component;
use Livewire\Features\SupportPageComponents\PageComponentConfig;
use Livewire\Features\SupportPageComponents\SupportPageComponents;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page of every record and of every list at a bare base, a content type's included: fills the head's
 * `PageMeta`, sets the blocks' `BlockContext`, gathers what the view prints and renders the view `ThemeViews` chooses
 * (the theme's, else `site.resource` or `site.resource-list`; a content type's `site.entry`, `site.term` or
 * `site.list`), or hands the page to the resource's own (`getPublicPages()`). The resource's `publicViewData()` and
 * `publicMeta()` (a content type's too) and then the modules' (`PublicPage`) come last.
 *
 * A content type's record is drawn from what content's views print (`entry`, `body`, `terms`, `galleries`; a term's
 * `records` a page at a time without a count; `contentPage()`), at today's cost: its image was loaded with the lookup,
 * then one query for its terms (a type with taxonomies on), one for its galleries' files (a gallery holding any) and,
 * on a term, two for the page of its records and their images.
 *
 * A record's page runs a fixed number of queries, whatever the depth of its tree: its ancestors (one per resource of
 * its chain that may hold them, usually one), its children (a tree only), the records filed under it a page at a time
 * (with their count), the fields' relations (one per relationship field made public) and the pictures of all of them
 * with the files of its public `MediaFile` and `Gallery` fields (one). The list runs its page, its count and its pictures. The resource's and the modules' hooks cost what they run.
 */
class ResourcePage
{
    public function __construct(
        private readonly Resources $resources,
        private readonly ResourcePaths $paths,
        private readonly DisplayFields $displayFields,
        private readonly ResourceImages $images,
        private readonly ContentTypes $types,
        private readonly BodyRenderer $renderer,
    ) {}

    /**
     * The page of a record, a preview (no index, never cached) when `$preview`; `$languageOff` when its language is
     * switched off. The alternates are whatever `ContentLocales` holds: the caller sets them first. `$home` draws it as
     * the language's home page (`HomePage`, the home record): the home's address as its canonical, the blocks' home
     * context, the home's view chain (`ThemeViews::home()`) and the record also as `record` (what `theme::home`
     * receives, null there without a record).
     */
    public function show(ResourceRecord $match, bool $preview, bool $languageOff, ?HataUser $viewer, bool $home = false): Response
    {
        $resource = $match->resource;
        $record = $match->model;
        $locale = $this->locales()->current()->code;
        $replaced = $resource->getPublicPages()['show'] ?? null;
        $canonical = $home ? $this->locales()->route('home') : $match->publicUrl($locale);

        // a content record needs no address of its own here: the home record (`HomeType`) has none
        if ($replaced === null && $resource instanceof ContentType && $record instanceof Entry) {
            return $this->contentPage($match, $resource, $record, $preview, $languageOff, $viewer, $canonical, $home);
        }

        $address = $this->resources->address($resource) ?? throw new LogicException("The resource [{$resource->key()}] has no public pages.");

        $title = $resource->getRecordTitle($record);

        // resolved here, not held: PageMeta is scoped to the request and this object may outlive it
        $meta = app(PageMeta::class)
            ->setTitle($title.' - '.SiteName::for($locale))
            ->setOgTitle($title)
            ->setDescription($this->description($address, $record))
            ->setNoindex($preview);

        if ($preview) {
            $meta->withoutTrackers();
        }

        if ($replaced !== null) {
            $meta->setCanonical($canonical);
            $parameters = ['record' => $record, 'resource' => $resource, 'locale' => $locale, 'preview' => $preview];
            app(PublicPage::class)->replaced(ResourceSource::KEY, $resource->target(), $match, null, $parameters);

            $response = $this->replaced($replaced, $parameters);

            return $preview ? tap($response, fn (Response $response) => $response->headers->set('Cache-Control', 'no-store')) : $response;
        }

        // resolved here, not held, as PageMeta: what the blocks' placement rules match, and what a menu's link to
        // this record marks as current
        $home
            ? app(BlockContext::class)->forHome(null)
            : app(BlockContext::class)->forResourceRecord($resource->key(), $record->getKey());

        $ancestors = $resource->getPublicAncestors($record, $this->ancestors($resource, $address, $record, $locale));
        $children = $address->treeRelation() === null
            ? new Collection
            : PublicResourceRecords::ordered($resource, PublicResourceRecords::withAddress($resource->getPublicChildrenQuery($record)))->get();
        $recordsQuery = $resource->getPublicRecordsQuery($record);
        $recordsResource = $recordsQuery === null ? null : $this->paths->publicResourceOf($recordsQuery->getModel());
        $records = $recordsQuery === null ? null : $this->page($recordsResource ?? $resource, $resource->filterPublicRecords($recordsQuery, $record));

        $form = ResourceForm::for($resource);
        $files = $this->images->load(
            [[$resource, [$record, ...$children]], [$recordsResource, $records?->items() ?? []]],
            $this->displayFields->mediaIds($form, $record, $address->publicFields()),
        );
        $image = $record->getRelation(ResourceImages::RELATION);
        $fields = $this->displayFields->forForm($form, $record, $address->publicFields(), $files);
        $galleries = [];
        $pictures = [$image];

        foreach ($fields as $field) {
            if ($field['kind'] === 'gallery') {
                $galleries[$field['name']] = $field['value'];
            }

            if ($field['kind'] === 'image' || $field['kind'] === 'gallery') {
                $pictures[] = $field['value'];
            }
        }

        $meta->setCanonical(self::withPage($canonical, $records?->currentPage() ?? 1))
            ->setImage($image);

        $breadcrumbs = [...$this->trail($resource, $locale, $ancestors), ['label' => $title, 'url' => null]];
        $meta->schema('breadcrumbs', SiteSchema::breadcrumbs($breadcrumbs));

        $data = [
            'record' => $record,
            'resource' => $resource,
            'fields' => $fields,
            'breadcrumbs' => $breadcrumbs,
            'ancestors' => $ancestors,
            'children' => $children,
            'records' => $records,
            'recordsResource' => $recordsResource,
            'image' => $image,
            'galleries' => $galleries,
            'pictures' => Pictures::of($pictures),
            'preview' => $preview,
            'languageOff' => $languageOff,
            'previewNote' => $this->previewNote($resource, $record, $preview, $languageOff),
            'editUrl' => $this->editUrl($resource, $record, $viewer),
        ];

        $resource->publicMeta($record, $meta);
        $data = app(PublicPage::class)->prepare(ResourceSource::KEY, $resource->target(), $match, null, $data, $resource->publicViewData($record));
        $views = app(ThemeViews::class);
        $view = $views->resource($resource, $record);
        $response = $views->response($home ? $views->home(null, $view) : $view, ThemeViews::builtInResource($resource, $record), $data);

        return $preview ? $response->header('Cache-Control', 'no-store') : $response;
    }

    /**
     * A content type's record or term (show()): the head from its SEO title and description, excerpt or body, its
     * share image and `og:type`; the view from content's chain (`ThemeViews::entry()`, `term()`, `home()`) with what
     * content's views print.
     */
    private function contentPage(ResourceRecord $match, ContentType $type, Entry $entry, bool $preview, bool $languageOff, ?HataUser $viewer, string $canonical, bool $home): Response
    {
        $taxonomy = $type->isTaxonomy();
        $recordsQuery = $type->getPublicRecordsQuery($entry);
        $records = $recordsQuery === null ? null : $this->simplePage($type, $type->filterPublicRecords($recordsQuery, $entry));

        // resolved here, not held: PageMeta is scoped to the request and this object may outlive it
        $meta = app(PageMeta::class)
            ->setTitle($entry->documentTitle())
            ->setOgTitle($type->supports('seo') && filled($entry->seo_title) ? (string) $entry->seo_title : $entry->title)
            ->setDescription($this->contentDescription($entry, $type))
            ->setCanonical(self::withPage($canonical, $records?->currentPage() ?? 1))
            ->setImage($taxonomy || ! $type->supports('image') ? null : $entry->image)
            ->setType($taxonomy || $type->hierarchical() ? 'website' : 'article')
            ->setNoindex($preview);

        if ($preview) {
            $meta->withoutTrackers();
        }

        if (! $home) {
            $meta->schema('breadcrumbs', SiteSchema::breadcrumbs($entry->breadcrumbs()))
                ->schema('article', SiteSchema::article($entry, $type, $canonical, $this->contentDescription($entry, $type)));
        }

        // resolved here, not held, as PageMeta: what the blocks' placement rules match
        $context = app(BlockContext::class);
        match (true) {
            $home => $context->forHome($entry),
            $taxonomy => $context->forTerm($entry),
            default => $context->forRecord($entry),
        };

        $views = app(ThemeViews::class);
        $builtIn = $taxonomy ? 'hata::site.term' : 'hata::site.entry';
        $view = match (true) {
            $home => $views->home($entry, $builtIn),
            $taxonomy => $views->term($entry),
            default => $views->entry($entry),
        };

        $galleries = $this->galleries($entry, $type);

        $data = [
            'entry' => $entry,
            'type' => $type,
            'records' => $records,
            'terms' => $this->termsOf($entry),
            // A part the type has switched off is not printed; its stored value is kept.
            'body' => $this->renderer->render($type->supports('body') ? $entry->body : null),
            'galleries' => $galleries,
            'pictures' => Pictures::of([$taxonomy || ! $type->supports('image') ? null : $entry->image, ...array_values($galleries)]),
            'preview' => $preview,
            'languageOff' => $languageOff,
            'previewNote' => PreviewNote::for($preview, $languageOff, $entry->state(), $entry->published_at),
            'editUrl' => $viewer?->can('update', $entry) ? $entry->editUrl() : null,
        ];

        if ($home) {
            // `theme::home` draws with or without a record: `record` is the home record there, null without one
            $data['record'] = $entry;
        }

        $type->publicMeta($entry, $meta);
        $data = app(PublicPage::class)->prepare(ResourceSource::KEY, $type->target(), $match, null, $data, $type->publicViewData($entry));
        $response = $views->response($view, $builtIn, $data);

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
        $label = $resource->publicListLabel();
        $replaced = $resource->getPublicPages()['list'] ?? null;

        $meta = app(PageMeta::class)
            ->setTitle($label.' - '.SiteName::for($locale))
            ->setOgTitle($label)
            ->setCanonical($url);

        if ($replaced !== null) {
            $parameters = ['resource' => $resource, 'locale' => $locale];
            app(PublicPage::class)->replaced(ResourceSource::KEY, $resource->target(), null, $resource, $parameters);

            return $this->replaced($replaced, $parameters);
        }

        // resolved here, not held, as PageMeta: what the blocks' placement rules match
        app(BlockContext::class)->forList($resource);

        if ($resource instanceof ContentType) {
            return $this->contentList($resource, (string) $url, $meta);
        }

        $records = $this->page($resource, $resource->getPublicListQuery());
        $this->images->load([[$resource, $records->items()]]);
        $meta->setCanonical(self::withPage((string) $url, $records->currentPage()));

        $data = app(PublicPage::class)->prepare(ResourceSource::KEY, $resource->target(), null, $resource, [
            'resource' => $resource,
            'records' => $records,
        ], $resource->publicListViewData());
        $views = app(ThemeViews::class);

        return $views->response($views->resourceList($resource), ThemeViews::builtInResourceList($resource), $data);
    }

    /**
     * A content type's list (list()): its public records in the current language, newest first, a page at a time
     * without a count (`simplePage()`), drawn by content's chain (`ThemeViews::list()`, `site.list`). Two queries, a
     * third for the rows' images.
     */
    private function contentList(ContentType $type, string $url, PageMeta $meta): Response
    {
        $records = $this->simplePage($type, $type->getPublicListQuery()->where('entries.locale', $this->locales()->current()->code));
        $meta->setCanonical(self::withPage($url, $records->currentPage()));

        $views = app(ThemeViews::class);

        return $views->response($views->list($type), 'hata::site.list', app(PublicPage::class)->prepare(ResourceSource::KEY, $type->target(), null, $type, [
            'type' => $type,
            'records' => $records,
        ], $type->publicListViewData()));
    }

    /**
     * An address with `?page=N` for a page after the first (the only query value a canonical keeps).
     */
    public static function withPage(string $url, int $page): string
    {
        return $page > 1 ? $url.'?page='.$page : $url;
    }

    /**
     * One page of a content type's public records (already narrowed to public), newest first, with only what a card
     * shows and its image (`publicPerPage()`). Prev/next links only (no count query).
     *
     * @param  Builder<Model>  $query
     * @return Paginator<int, Model>
     */
    private function simplePage(ContentType $type, Builder $query): Paginator
    {
        return $query
            ->with(['image' => fn (Relation $image) => $image->select(Media::PUBLIC_COLUMNS)])
            ->orderByDesc('entries.published_at')
            ->orderByDesc('entries.id')
            ->simplePaginate($type->publicPerPage(), ['entries.id', 'entries.type', 'entries.locale', 'entries.title', 'entries.path', 'entries.excerpt', 'entries.image_id', 'entries.published_at'])
            ->withQueryString();
    }

    /**
     * The text the head describes a content record with: the SEO description when the type has SEO, else the excerpt
     * when it has one, else the body when it has one (the head cuts it down).
     */
    private function contentDescription(Entry $entry, ContentType $type): ?string
    {
        if ($type->supports('seo') && filled($entry->seo_description)) {
            return $entry->seo_description;
        }

        if ($type->supports('excerpt') && filled($entry->excerpt)) {
            return $entry->excerpt;
        }

        return $type->supports('body') ? $entry->body : null;
    }

    /**
     * The live terms a content record is filed under, by taxonomy key, for its page. One query, only for a type with
     * taxonomies that are on.
     *
     * @return array<string, list<Entry>>
     */
    private function termsOf(Entry $entry): array
    {
        $taxonomies = array_filter($this->types->taxonomiesOf($entry->type), fn (ContentType $taxonomy): bool => $this->types->isActive($taxonomy->key())
            && $taxonomy->publicBase($entry->locale) !== null);

        if ($taxonomies === []) {
            return [];
        }

        $terms = [];

        foreach ($entry->terms()->whereIn('entries.type', array_keys($taxonomies))->orderBy('entries.title')->get(['entries.id', 'entries.type', 'entries.locale', 'entries.title', 'entries.path']) as $term) {
            $terms[$term->type][] = $term;
        }

        return $terms;
    }

    /**
     * The images of a content record's gallery fields, by field name, in the order they were picked. One query, and
     * only for a record whose type has a gallery with something in it.
     *
     * @return array<string, list<Media>>
     */
    private function galleries(Entry $entry, ContentType $type): array
    {
        $ids = [];

        foreach ($type->valueFields() as $field) {
            if ($field instanceof Gallery) {
                $ids[$field->name] = $field->mediaIds($entry->fieldValue($field->name));
            }
        }

        $all = array_values(array_unique(array_merge(...array_values($ids))));

        if ($all === []) {
            return [];
        }

        $files = Media::query()->whereKey($all)->get()->keyBy('id');
        $galleries = [];

        foreach ($ids as $name => $fieldIds) {
            $images = [];

            foreach ($fieldIds as $id) {
                $file = $files->get($id);

                if ($file instanceof Media && $file->isImage()) {
                    $images[] = $file;
                }
            }

            if ($images !== []) {
                $galleries[$name] = $images;
            }
        }

        return $galleries;
    }

    /**
     * The address of the list of the base the resource's records sit at, in the language; null without a base there,
     * at the root (the bare root is the home page) and for a base owner without a list (`hasPublicList()`).
     */
    public function listUrl(Resource $resource, string $locale): ?string
    {
        $base = $this->resources->baseFor($resource, $locale);

        return $base === null || $base === '' || ! $this->resources->baseOwner($resource)->hasPublicList()
            ? null
            : $this->locales()->route('content', ['path' => $base], $locale);
    }

    /**
     * A page of a list's records in the current language, those with an address, in the resource's `defaultSort()`
     * (its key breaking ties; `PublicResourceRecords::inLanguage()`): one query for the rows and one for the count.
     *
     * @param  Builder<Model>  $query
     * @return LengthAwarePaginator<int, Model>
     */
    private function page(Resource $resource, Builder $query): LengthAwarePaginator
    {
        return PublicResourceRecords::inLanguage($resource, $query, $this->locales()->current()->code)
            ->paginate($resource->publicPerPage())
            ->withQueryString();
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
            $ancestors = $ancestors->concat(PublicResourceRecords::ownColumns($holder->getPublicEloquentQuery())
                ->when($holder->isTranslatable(), fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
                ->whereIn($model->qualifyColumn('path'), $prefixes)
                ->get());
        }

        return $ancestors->sortBy(fn (Model $ancestor): int => substr_count((string) $ancestor->getAttribute('path'), '/'))->values();
    }

    /**
     * The trail above a record: its base's list (when it has one there), then its ancestors, each with its address.
     *
     * @param  Collection<int, Model>  $ancestors
     * @return list<array{label: string, url: string|null}>
     */
    private function trail(Resource $resource, string $locale, Collection $ancestors): array
    {
        $owner = $this->resources->baseOwner($resource);
        $listUrl = $this->listUrl($resource, $locale);
        // no list at the root (or for an owner without one): the trail starts at the ancestors
        $trail = $listUrl === null ? [] : [['label' => $owner->publicListLabel(), 'url' => $listUrl]];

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

        return $resource->hasPage('edit') ? $resource->getUrl('edit', ['record' => $record->getKey()]) : null;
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
