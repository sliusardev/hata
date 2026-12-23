<?php

namespace Hata\Models;

use Hata\Blocks\BlockFields;
use Hata\Content\ContentType;
use Hata\Content\Types\HomeType;
use Hata\Contracts\HataUser;
use Hata\Contracts\UsesMedia;
use Hata\Database\Factories\EntryFactory;
use Hata\Enums\EntryStatus;
use Hata\Models\Concerns\HasBlockSlug;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Resources\Concerns\HasAuthor;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use Hata\Resources\Concerns\UsesMediaAsResource;
use Hata\Resources\Resource;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\DisplayFields;
use Hata\Support\Content\FieldValues;
use Hata\Support\Content\PublicRecords;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicRecord;
use Hata\Support\Search\IndexText;
use Hata\Support\Seo\SiteName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * One content record in one language (a page, a post, a term, a block). Soft deletes are the trash. It is a resource's
 * model: a routable type's records have public pages (`HasPublicAddress`: every Eloquent save keeps the slug and path),
 * a block type's have internal ones (`HasBlockSlug`); its translations are a group on `entry_group_id` (`Translatable`,
 * a row of `entry_groups` the anchor that blocks' placements, the home page and menu links point at), its publishing
 * `Publishable`'s, its author `HasAuthor`'s, and the values of its type's shared fields its own `shared` JSON, the same
 * on every record of the group.
 *
 * @property int $id
 * @property int $entry_group_id
 * @property string $type
 * @property string $locale
 * @property int|null $parent_id
 * @property int|null $author_id
 * @property string $title
 * @property string $slug
 * @property string $path
 * @property string|null $body
 * @property string|null $excerpt
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property int|null $image_id
 * @property array<string, mixed>|null $fields
 * @property array<string, mixed>|null $shared
 * @property string|null $template
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property string|null $search_index
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EntryGroup $group
 * @property-read Entry|null $parent
 * @property-read Collection<int, Entry> $children
 * @property-read Collection<int, Entry> $groupRecords
 */
#[Fillable([
    'entry_group_id', 'type', 'locale', 'parent_id', 'author_id', 'title', 'slug', 'path', 'body', 'excerpt',
    'seo_title', 'seo_description', 'image_id', 'fields', 'shared', 'template', 'status', 'published_at',
])]
#[UseFactory(EntryFactory::class)]
class Entry extends Model implements PublicRecord, UsesMedia
{
    use HasAuthor;
    use HasBlockSlug;

    /** @use HasFactory<EntryFactory> */
    use HasFactory;

    // before the search index (`HasSearchIndex`): its `saving` hook reads the slug these make
    use HasPublicAddress;
    use HasSearchIndex, Searchable {
        Searchable::scopeSearch insteadof HasSearchIndex;
    }
    use Publishable;
    use SoftDeletes;
    use Translatable;

    // its `forgetMedia()`; the label and the link are the entry's own
    use UsesMediaAsResource;

    /**
     * What a row of a list, or a record's name and link elsewhere, reads: never the body, the excerpt, the SEO texts or
     * the search index.
     */
    public const array LIST_COLUMNS = [
        'id', 'entry_group_id', 'type', 'locale', 'parent_id', 'author_id', 'image_id', 'title', 'slug', 'path',
        'template', 'status', 'published_at', 'fields', 'shared', 'created_at', 'updated_at', 'deleted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'shared' => 'array',
        ];
    }

    /**
     * What the admin list's search looks in: the title and the slug, and what the type adds (its excerpt, the
     * fields it declares searchable; a shared field's value from `shared`). One column, so a search costs
     * the same whatever a type adds.
     */
    protected function searchIndexSource(): string
    {
        $parts = [$this->title.' '.$this->slug];
        $type = app(ContentTypes::class)->find((string) $this->type);

        if ($type === null) {
            return $parts[0];
        }

        if ($type->searchesExcerpt()) {
            $parts[] = (string) $this->excerpt;
        }

        foreach ($type->searchableFields() as $field) {
            $stored = $field->isShared ? ($this->shared[$field->name] ?? null) : ($this->fields[$field->name] ?? null);

            $parts[] = IndexText::ofField($field->searchText($stored));
        }

        return implode(' ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /**
     * The index the resource engine writes (`Searchable::fillSearchIndex()`, on the saved record, on the other records
     * of its group when a shared field changes, on a linked record) is the entry's own: the same as the `saving` hook's.
     *
     * @param  array<int|string, mixed>  $texts
     */
    protected function searchIndexOf(array $texts): string
    {
        return IndexText::whole($this->searchIndexSource());
    }

    /**
     * Stores the search index again when it no longer matches the record (a shared field changed in another
     * translation, a field was made searchable), without touching the record's dates. Says whether it changed.
     */
    public function refreshSearchIndex(): bool
    {
        $index = IndexText::whole($this->searchIndexSource());

        if ($index === $this->search_index) {
            return false;
        }

        static::withTrashed()->whereKey($this->getKey())->toBase()->update(['search_index' => $index]);
        $this->setAttribute('search_index', $index)->syncOriginalAttribute('search_index');

        return true;
    }

    /**
     * @return BelongsTo<EntryGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(EntryGroup::class, 'entry_group_id');
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The public records directly under this one, in its language, by address, their image loaded (what a theme
     * lists on a section's page). One query, remembered for the request (`PublicRecords`).
     *
     * @return Collection<int, Entry>
     */
    public function subpages(): Collection
    {
        return app(PublicRecords::class)->childrenOf($this);
    }

    /**
     * The record this one sits under, when it is public; null at the top. One query, remembered for the request.
     */
    public function parentPage(): ?self
    {
        return app(PublicRecords::class)->parentOf($this);
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    /**
     * Loads the image a public page shows: one query when the record has one and its type has the `image` part, else
     * none. A type with the part switched off keeps the stored id, and its `image` is null.
     */
    public function loadPublicImage(): void
    {
        if ($this->image_id === null) {
            return;
        }

        $this->type()->supports('image') ? $this->load('image') : $this->setRelation('image', null);
    }

    /**
     * The group column of `Translatable`: the key of the group's `entry_groups` anchor row.
     */
    public function translationGroupColumn(): string
    {
        return 'entry_group_id';
    }

    /**
     * A record that starts a group of its own gets a new anchor row of its type.
     */
    public function newTranslationGroup(): int
    {
        return (int) EntryGroup::query()->create(['type' => $this->type])->getKey();
    }

    /**
     * A group that gained or lost a record: its anchor row's `updated_at` moves (the sitemap's Last-Modified reads
     * it), and an anchor row no record points at any more (trashed ones counted) goes, with a block's placement
     * (`EntryGroup::deleteEmptied()`). Two queries.
     */
    public function touchTranslationGroup(string|int $group): void
    {
        if (! self::withTrashed()->where('entry_group_id', $group)->exists()) {
            EntryGroup::deleteEmptied([(int) $group]);

            return;
        }

        EntryGroup::query()->whereKey($group)->touch();
    }

    /**
     * The terms the record is filed under: live records of the taxonomies of its type, in its language.
     *
     * @return BelongsToMany<Entry, $this>
     */
    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'entry_terms', 'entry_id', 'term_id');
    }

    /**
     * For a term: the records filed under it.
     *
     * @return BelongsToMany<Entry, $this>
     */
    public function termRecords(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'entry_terms', 'term_id', 'entry_id');
    }

    /**
     * The ids of the translations, in a language, of the terms the record is filed under: what a translation of
     * the record, or the record moved to that language, is filed under. Two queries, none without terms.
     *
     * @return list<int>
     */
    public function termIdsIn(string $locale): array
    {
        return self::translationIds($this->terms()->pluck('entries.id')->all(), $locale);
    }

    /**
     * The ids of the live translations, in a language, of the given records. Two queries, none for no ids.
     *
     * @param  array<array-key, int|string>  $ids
     * @return list<int>
     */
    public static function translationIds(array $ids, string $locale): array
    {
        if ($ids === []) {
            return [];
        }

        $groups = self::query()->whereKey($ids)->pluck('entry_group_id');

        return $groups->isEmpty() ? [] : array_values(self::query()->where('locale', $locale)->whereIn('entry_group_id', $groups)->pluck('id')->all());
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    /**
     * The records under a path: same type and language, path starting with it and `/`. The one definition of a
     * subtree by path.
     *
     * @param  Builder<static>  $query
     */
    public function scopeUnder(Builder $query, string $type, string $locale, string $path): void
    {
        $query->where('type', $type)->where('locale', $locale)->where('path', 'like', $path.'/%');
    }

    public function type(): ContentType
    {
        return app(ContentTypes::class)->get($this->type);
    }

    /**
     * The record's edit page in the admin (`ContentType::getUrl('edit')`).
     */
    public function editUrl(): string
    {
        return $this->type()->getUrl('edit', ['record' => $this->id]);
    }

    /**
     * How deep the record sits: 0 at the top of the tree.
     */
    public function depth(): int
    {
        return substr_count($this->path, '/');
    }

    /**
     * The records under this one (same type and language, path starting with this path and `/`) in the same state:
     * the live ones for a live record (what trashing takes along), the trashed ones for a trashed record. One query.
     */
    public function descendantsCount(): int
    {
        return $this->descendants()
            ->when($this->trashed(), fn (Builder $query) => $query->onlyTrashed())
            ->count();
    }

    /**
     * Records under this one, by path: same type and language, path starting with this path and `/`. Live ones
     * only unless the caller asks for trashed ones.
     *
     * @return Builder<Entry>
     */
    public function descendants(): Builder
    {
        return self::query()->under($this->type, $this->locale, $this->path);
    }

    /**
     * The `<title>` of the public page: the SEO title alone when set, else the title, " - " and the site name. The
     * form's search preview (resources/js/entry-form.js) follows the same rule.
     */
    public function documentTitle(): string
    {
        if (filled($this->seo_title) && $this->type()->supports('seo')) {
            return (string) $this->seo_title;
        }

        return $this->title.' - '.SiteName::for($this->locale);
    }

    /**
     * The public address in the record's language (the `content` route): the language prefix (none for the default
     * one), the base of the type's registered public address there (`ContentType::publicBase()`), then the path. No
     * query.
     *
     * A home record (`HomeType`) answers with the home address in its language (`HomeType::recordUrl()`).
     *
     * @throws LogicException when the type's address has no base in the record's language (an address of its own that
     *                        leaves the language out; `ContentType::getPublicUrl()` gives null there)
     */
    public function url(bool $absolute = true): string
    {
        $type = $this->type();

        if ($type instanceof HomeType) {
            return $type->recordUrl($this, $absolute);
        }

        $base = $type->publicBase($this->locale)
            ?? throw new LogicException("The record [{$this->id}] of the content type [{$this->type}] has no public address in [{$this->locale}].");

        return app(ContentLocales::class)->route(
            'content',
            ['path' => $base === '' ? $this->path : $base.'/'.$this->path],
            $this->locale,
            $absolute,
        );
    }

    /**
     * The absolute public address (PublicRecord): url() in the record's own language; a record lives in one
     * language, so `$locale` changes nothing (its translations are the other records of its group).
     */
    public function publicUrl(?string $locale = null): string
    {
        return $this->url();
    }

    public function publicLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * The publication date in words, in the site's timezone, for a record of a type that is a feed (flat, with a
     * publication date: posts); null for a page, a term and a record without a date.
     */
    public function publishedOn(): ?string
    {
        $type = $this->type();

        if ($type->hierarchical() || $type->isTaxonomy() || ! $type->supports('publication') || $this->published_at === null) {
            return null;
        }

        return $this->published_at->tz((string) config('hata.panel.timezone'))->isoFormat('LL');
    }

    /**
     * The way to the record for a breadcrumb trail, after the home page: its type's list when the type has one, then
     * the record itself (`url` null: it is the page shown). No query, so a page's parents are not in it.
     *
     * @return list<array{label: string, url: ?string}>
     */
    public function breadcrumbs(): array
    {
        $list = $this->type()->listUrl($this->locale);

        return [
            ...($list === null ? [] : [['label' => $this->type()->publicListLabel(), 'url' => $list]]),
            ['label' => $this->title, 'url' => null],
        ];
    }

    /**
     * The record's own fields as rows a view prints without knowing the field classes (see `DisplayFields`).
     *
     * @return list<array{name: string, label: string, kind: string, value: mixed, iso?: string}>
     */
    public function displayFields(): array
    {
        return app(DisplayFields::class)->of($this);
    }

    /**
     * A field's value: from `shared` for a shared field, from `fields` otherwise.
     */
    public function fieldValue(string $name): mixed
    {
        if ($this->type()->field($name)?->isShared) {
            return $this->shared[$name] ?? null;
        }

        return $this->fields[$name] ?? null;
    }

    /**
     * Every field of the record by its name, ready to print as a block's are (`FieldValues`): a file is its `Media`, a
     * gallery a list of them, a link `{url, label, current}`, rows a list of arrays, rich text an `HtmlString`. For a
     * page whose layout is code and whose texts are fields (a site's `HomeType`): call it once, in the type's
     * `publicViewData()`. One query for the files, one for the links' targets.
     *
     * @return array<string, mixed>
     */
    public function publicFields(): array
    {
        $values = FieldValues::load(BlockFields::mediaIds($this, body: false), BlockFields::links($this), app(BodyRenderer::class));
        $fields = [];

        foreach ($this->type()->valueFields() as $field) {
            $fields[$field->name] = $values->value($field, $this->fieldValue($field->name));
        }

        return $fields;
    }

    /**
     * The translation of the record's parent in a language: the parent a translation of this record gets there.
     * Null without a parent or when it has none in that language. One query.
     */
    public function parentTranslation(string $locale): ?self
    {
        if ($this->parent_id === null) {
            return null;
        }

        return self::query()
            ->where('locale', $locale)
            ->where('entry_group_id', self::query()->select('entry_group_id')->whereKey($this->parent_id))
            ->first();
    }

    /**
     * The form data of a new translation of this record into a language as an empty form: the shared fields with the
     * group's values, every other field at its default, the parent's and the terms' translations in that language,
     * the record's theme template, and empty texts, image, SEO and slug as a draft. The author is left to the page
     * (the actor). Nothing is stored. `copyFor()` is the same with this record's texts copied.
     *
     * @return array<string, mixed>
     */
    public function blankFor(string $locale): array
    {
        $fields = [];

        foreach ($this->type()->valueFields() as $field) {
            $fields[$field->name] = $field->isShared ? $field->toForm($this->fieldValue($field->name)) : $field->formValueOf(null, false);
        }

        return [
            'title' => '',
            'slug' => '',
            'parent_id' => $this->parentTranslation($locale)?->id,
            'terms' => app(ContentTypes::class)->taxonomiesOf($this->type) === [] ? [] : $this->termIdsIn($locale),
            'author_id' => null,
            'image_id' => null,
            'status' => EntryStatus::Draft->value,
            'published_at' => null,
            'excerpt' => '',
            'seo_title' => '',
            'seo_description' => '',
            'body' => '',
            'fields' => $fields,
            'template' => $this->template,
        ];
    }

    /**
     * The form data of a new translation of this record into a language: a copy of its texts, image, author, SEO,
     * fields (shared ones carry the group's values) and theme template, the parent's translation in that language
     * (or none), an empty slug and the draft status. Nothing is stored.
     *
     * @return array<string, mixed>
     */
    public function copyFor(string $locale): array
    {
        $parentId = $this->parentTranslation($locale)?->id;

        $fields = [];

        foreach ($this->type()->valueFields() as $field) {
            $fields[$field->name] = $field->toForm($this->fieldValue($field->name));
        }

        return [
            'title' => $this->title,
            'slug' => '',
            'parent_id' => $parentId,
            'terms' => app(ContentTypes::class)->taxonomiesOf($this->type) === [] ? [] : $this->termIdsIn($locale),
            'author_id' => $this->author_id,
            'image_id' => $this->image_id,
            'status' => EntryStatus::Draft->value,
            'published_at' => null,
            'excerpt' => $this->excerpt,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'body' => $this->body,
            'fields' => $fields,
            'template' => $this->template,
        ];
    }

    /**
     * "Page: About us", by the type's label.
     */
    public function mediaUsageLabel(string $field): string
    {
        return __('hata::content.usage.entry', ['type' => $this->typeLabel(), 'title' => $this->title]);
    }

    /**
     * The record's edit page (read-only while it is in the trash), for a viewer who may view the type.
     */
    public function mediaUsageUrl(string $field, ?HataUser $viewer): ?string
    {
        // A type that is switched off has no admin pages to link to.
        if ($viewer === null || ! app(ContentTypes::class)->isActive($this->type) || ! Gate::forUser($viewer)->allows('view', $this)) {
            return null;
        }

        return $this->editUrl();
    }

    /**
     * The resource whose form names the record's media usages (`UsesMediaAsResource::forgetMedia()`): its type. A
     * deleted file is taken out of the field that uses it: the image (`image_id`), the body, a field in `fields` or
     * `shared` (each record of a group holds its own usage of a shared file). A field in `fields` or `shared` its type
     * no longer declares is left as it is.
     */
    private function mediaResource(): ?Resource
    {
        return app(ContentTypes::class)->find($this->type);
    }

    /**
     * The type's label, or its key when the type is no longer registered.
     */
    public function typeLabel(): string
    {
        return app(ContentTypes::class)->find($this->type)?->modelLabel() ?? $this->type;
    }
}
