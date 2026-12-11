<?php

namespace Hata\Support\Content;

use Hata\Blocks\BlockContext;
use Hata\Content\ContentType;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Gallery;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\PublicSite\PreviewNote;
use Hata\Support\PublicSite\PublicPage;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Response;

/**
 * The public page of one record or term: fills the head's `PageMeta` and renders the view `ThemeViews` chooses (the
 * theme's, else `site.entry` or `site.term`) with what they print, after the modules' hooks aimed at its type
 * (`Hata::publicViewData()`, `Hata::publicMeta()`, `PublicPage`). Used by `ContentSource` and by the home page.
 */
class EntryPage
{
    /**
     * How many records a list page shows.
     */
    public const int PER_PAGE = 12;

    public function __construct(
        private readonly ContentTypes $types,
        private readonly BodyRenderer $renderer,
    ) {}

    /**
     * The page of a record, a preview (no index, never cached) when `$preview`. `$canonical` replaces the record's
     * own address (the home page's). The alternates are whatever `ContentLocales` holds: the caller sets them first
     * when they differ from the default. `$home` draws it through the home page's chain (`theme::home` first).
     */
    public function response(Entry $entry, ?HataUser $viewer, bool $preview, bool $languageOff, ?string $canonical = null, bool $home = false): Response
    {
        $type = $entry->type();
        $taxonomy = $type->isTaxonomy();
        $records = $taxonomy ? $this->filedUnder($entry) : null;

        // resolved here, not held: PageMeta is scoped to the request and this object may outlive it
        app(PageMeta::class)
            ->setTitle($entry->documentTitle())
            ->setOgTitle($type->supports('seo') && filled($entry->seo_title) ? (string) $entry->seo_title : $entry->title)
            ->setDescription($this->description($entry, $type))
            ->setCanonical(self::withPage($canonical ?? $entry->url(), $records?->currentPage() ?? 1))
            ->setImage($taxonomy || ! $type->supports('image') ? null : $entry->image)
            ->setType($taxonomy || $type->hierarchical() ? 'website' : 'article')
            ->setNoindex($preview);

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

        $galleries = $this->galleries($entry);

        $data = app(PublicPage::class)->prepare(ContentSource::KEY, 'content.'.$entry->type, $entry, null, [
            'entry' => $entry,
            'type' => $type,
            'records' => $records,
            'terms' => $this->termsOf($entry),
            // A part the type has switched off is not printed; its stored value is kept.
            'body' => $this->renderer->render($type->supports('body') ? $entry->body : null),
            'galleries' => $galleries,
            'pictures' => $this->pictures($taxonomy || ! $type->supports('image') ? null : $entry->image, $galleries),
            'preview' => $preview,
            'languageOff' => $languageOff,
            'previewNote' => PreviewNote::for($preview, $languageOff, $entry->state(), $entry->published_at),
            'editUrl' => $viewer?->can('update', $entry)
                ? route('admin.content.edit', ['type' => $entry->type, 'entry' => $entry->id])
                : null,
        ]);
        $response = $views->response($view, $builtIn, $data);

        return $preview ? $response->header('Cache-Control', 'no-store') : $response;
    }

    /**
     * The text the head describes the page with: the SEO description when the type has SEO, else the excerpt when it
     * has one, else the body when it has one (the head cuts it down).
     */
    private function description(Entry $entry, ContentType $type): ?string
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
     * An address with `?page=N` for a page after the first (the only query value a canonical keeps).
     */
    public static function withPage(string $url, int $page): string
    {
        return $page > 1 ? $url.'?page='.$page : $url;
    }

    /**
     * One page of public records, newest first, with only what a card shows and its image. Prev/next links only
     * (no count query).
     *
     * @param  Builder<Entry>  $query
     * @return Paginator<int, Entry>
     */
    public function page(Builder $query): Paginator
    {
        return $query
            ->public()
            ->with(['image' => fn (BelongsTo $image) => $image->select(Media::PUBLIC_COLUMNS)])
            ->orderByDesc('entries.published_at')
            ->orderByDesc('entries.id')
            ->simplePaginate(self::PER_PAGE, ['entries.id', 'entries.type', 'entries.locale', 'entries.title', 'entries.path', 'entries.excerpt', 'entries.image_id', 'entries.published_at'])
            ->withQueryString();
    }

    /**
     * The public records filed under a term, newest first, a page at a time: records of the types the taxonomy
     * classifies that are switched on, in the term's language.
     *
     * @return Paginator<int, Entry>
     */
    private function filedUnder(Entry $term): Paginator
    {
        $types = array_values(array_filter($term->type()->taxonomyOf(), fn (string $key): bool => $this->types->isActive($key) && $this->types->get($key)->routable()));

        // No select here: page() names the columns a card needs (a select would bring the bodies along).
        return $this->page($term->termRecords()->getQuery()->whereIn('entries.type', $types));
    }

    /**
     * The live terms a record is filed under, by taxonomy key, for its page. One query, only for a type with
     * taxonomies that are on.
     *
     * @return array<string, list<Entry>>
     */
    private function termsOf(Entry $entry): array
    {
        $taxonomies = array_filter($this->types->taxonomiesOf($entry->type), fn (ContentType $taxonomy): bool => $this->types->isActive($taxonomy->key()));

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
     * Every picture of the record in one list, for a page that shows them together: its own image first, then the
     * galleries' images in their order, each file once. No query: both are loaded already.
     *
     * @param  array<string, list<Media>>  $galleries
     * @return list<Media>
     */
    private function pictures(?Media $image, array $galleries): array
    {
        $pictures = [];

        foreach ([$image === null ? [] : [$image], ...array_values($galleries)] as $images) {
            foreach ($images as $picture) {
                $pictures[$picture->id] ??= $picture;
            }
        }

        return array_values($pictures);
    }

    /**
     * The images of the record's gallery fields, by field name, in the order they were picked. One query, and only
     * for a record whose type has a gallery with something in it.
     *
     * @return array<string, list<Media>>
     */
    private function galleries(Entry $entry): array
    {
        $ids = [];

        foreach ($entry->type()->fields() as $field) {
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
}
