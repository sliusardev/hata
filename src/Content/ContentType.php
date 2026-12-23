<?php

namespace Hata\Content;

use Closure;
use Hata\Content\Columns\EntryDateColumn;
use Hata\Content\Columns\EntryTitleColumn;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryStatus;
use Hata\Forms\Components\Contracts\Container;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\SeoPreview;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\Terms;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Schema;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Rules\PublicSlug;
use Hata\Support\Admin\Forms\FormContext;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\PublicEntries;
use Hata\Support\Database\ColumnsSql;
use Hata\Support\Localization\ContentLocales;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\Layout\Component;
use Hata\Tables\Columns\TextColumn;
use Hata\Themes\Themes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use ReflectionMethod;

/**
 * One kind of content: a ready-made resource over the `entries` table (`Resource`, kind `Content`), drawn and saved
 * by the resource engine at `<admin>/content/<key>`. A type declares its key, its tree shape, its address segment and
 * its extra fields (`fields()`); `form()` lays out the common parts it `supports()` with those fields, and any
 * `Resource` hook (`beforeSave()`, `deletionDenial()`, `recordActions()` …) is open to it.
 *
 * `key()` (the stored `entries.type`, the admin address segment and the permission group) is required: it overrides
 * `Resource::key()`, and a type that does not declare it is refused when it registers (`ContentTypes::register()`).
 */
abstract class ContentType extends Resource
{
    /**
     * The names of Hata's own content form (`form()`, the Publication, language and Address cards): a type's own field
     * may not take one (`ContentTypes::register()`), since `$get()` in its fields reads its own fields by their names.
     * Held equal to `form()` by a test.
     */
    public const array FORM_KEYS = [
        'title', 'slug', 'body', 'excerpt', 'seo_title', 'seo_description', 'seo_preview', 'image_id', 'status',
        'published_at', 'author_id', 'template', 'parent_id', 'locale',
    ];

    /**
     * The start of the name of a taxonomy's terms field in the form (`Terms`): `terms_<taxonomy>`.
     */
    public const string TERMS_PREFIX = 'terms_';

    /**
     * @var class-string<Model>
     */
    public static string $model = Entry::class;

    /**
     * `walked()`'s memo: the interface language it was built in, the fields in order and by name.
     *
     * @var array{0: string, 1: list<Field>, 2: array<string, Field>}|null
     */
    private ?array $walked = null;

    public function kind(): ResourceKind
    {
        return ResourceKind::Content;
    }

    /**
     * The type's records: `entries` of its key.
     *
     * @return Builder<Model>
     */
    public function getEloquentQuery(): Builder
    {
        /** @var Builder<Model> */
        return Entry::query()->ofType($this->key());
    }

    /**
     * A new record of the type: an `Entry` that already carries the type's key.
     */
    public function newModel(): Model
    {
        return new Entry(['type' => $this->key()]);
    }

    /**
     * `content.<key>`: the target of the type's own list columns, filters, actions and form cards.
     */
    public function target(): string
    {
        return "content.{$this->key()}";
    }

    /**
     * Its own target, every content list (`content.*`) and its group (`content.@records`, `content.@taxonomies` or
     * `content.@blocks`): the targets content registrations use. A type does not answer `resources.*`.
     *
     * @return list<string>
     */
    public function targets(): array
    {
        $group = match (true) {
            $this instanceof BlockType => 'content.@blocks',
            $this->isTaxonomy() => 'content.@taxonomies',
            default => 'content.@records',
        };

        return [$this->target(), 'content.*', $group];
    }

    /**
     * Whether the type is switched on (Site settings → Content types; a taxonomy while a type it classifies is): off,
     * its menu item is hidden and its pages answer 404. In memory.
     */
    public function isAvailable(): bool
    {
        return app(ContentTypes::class)->isActive($this->key());
    }

    /**
     * `parent` for a tree type, else none.
     */
    public function treeRelation(): ?string
    {
        return $this->hierarchical() ? 'parent' : null;
    }

    /**
     * How the type's records are addressed (`Resource::publicAddress()`): at `base()` in each language (`''` where the
     * type has none: at the root, one address space with every root owner), asked once per language when an address
     * first needs it, a tree through `parent` when `hierarchical()`, and the excerpt as the head's description where the
     * type `supports()` it (read by a replaced show page; content's own page builds its head itself). Null for a block
     * type (no addresses). A type may return its own address, as any resource: every address of its records is then
     * built from it (`publicBase()`), whatever `base()` says. Built when the type registers, in memory: no `base()` call
     * and no query.
     */
    public function publicAddress(): ?PublicAddress
    {
        if (! $this->routable()) {
            return null;
        }

        $address = PublicAddress::base(fn (string $locale): string => trim((string) $this->base($locale), '/'));

        if ($this->hierarchical()) {
            $address = $address->nestedIn('parent');
        }

        return $this->supports('excerpt') ? $address->description('excerpt') : $address;
    }

    /**
     * The base of the type's addresses in the language as its registered public address gives it (`publicAddress()`,
     * which the lookup, a record's `Entry::url()`, the list's address, the sitemap and the menus all read): `''` at the
     * root, null where the type has no pages (a block type, or an address of its own that leaves the language out).
     * In memory, no query.
     */
    public function publicBase(string $locale): ?string
    {
        return (app(Resources::class)->address($this) ?? $this->publicAddress())?->baseFor($locale);
    }

    /**
     * The type's rows of the shared `entries` table: `type` is its key.
     *
     * @param  Builder<Model>  $query
     */
    public function addressScope(Builder $query): void
    {
        $query->where($query->qualifyColumn('type'), $this->key());
    }

    /**
     * Whether the entry is of this type (`entries.type`). In memory.
     */
    public function ownsRecord(Model $record): bool
    {
        return $record instanceof Entry && $record->getAttribute('type') === $this->key();
    }

    /**
     * The entries' unique index of a path: `(type, locale, path)`.
     *
     * @return list<string>
     */
    public function pathIndex(): array
    {
        return ['type', 'locale', 'path'];
    }

    /**
     * A user who may create or edit the type's records may also open them (content's `viewAny`); the other actions
     * are the permission `<key>.<action>`.
     */
    public function can(string $action, HataUser $user, ?Model $record = null): bool
    {
        $gate = Gate::forUser($user);
        $ability = ['view' => 'view', 'create' => 'create', 'edit' => 'update', 'delete' => 'delete', 'restore' => 'restore', 'forceDelete' => 'forceDelete'][$action] ?? null;

        if ($ability === null) {
            return parent::can($action, $user, $record);
        }

        // through `EntryPolicy` (and a site's gate rules on entries): a record's own ability, else the type's
        if ($record instanceof Entry && $ability !== 'create') {
            // a partial row (the language card's) is of this type: its query is the type's (a copy carries it, the
            // caller's row is left as it was)
            if (! array_key_exists('type', $record->getAttributes())) {
                $record = (clone $record)->setRawAttributes([...$record->getAttributes(), 'type' => $this->key()], true);
            }

            return $gate->allows($ability, $record);
        }

        return match ($ability) {
            'view' => $gate->allows('viewAny', [Entry::class, $this->key()]),
            'create' => $gate->allows('create', [Entry::class, $this->key()]),
            default => parent::can($action, $user, $record),
        };
    }

    /**
     * An empty new translation keeps its source's theme template.
     */
    public function carriedToTranslation(): array
    {
        return ['template'];
    }

    /**
     * The Publication card, unless the type drops the `publication` part (a taxonomy too).
     */
    public function publishesInForm(): bool
    {
        return $this->supports('publication');
    }

    /**
     * The author in the Publication card, unless the type drops the `author` part, or the `publication` part that holds
     * it (`without()`).
     */
    public function authoredInForm(): bool
    {
        return $this->publishesInForm() && $this->supports('author');
    }

    /**
     * A new record of a type without the `publication` part is published as it is saved (a term, a block without the
     * part: always public). A new translation of a type that declares no shared field (any more), whose `shared`
     * column the engine does not copy, still carries the group's values (one query, on that create only).
     *
     * @param  array<string, mixed>  $data
     */
    public function beforeCreate(Model $record, array $data): void
    {
        if (! $this->publishesInForm()) {
            $record->setAttribute('status', EntryStatus::Published);
            $record->setAttribute('published_at', now());
        }

        if ($record instanceof Entry && $record->getAttribute('entry_group_id') !== null
            && $this->sharedFields() === []) {
            $record->setAttribute('shared', Entry::query()->withTrashed()->where('entry_group_id', $record->entry_group_id)->whereNotNull('shared')->first(['shared'])?->shared);
        }
    }

    /**
     * A term with records filed under it keeps its language (decision 63).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException keyed `locale`
     */
    public function beforeSave(Model $record, array $data): void
    {
        if ($record instanceof Entry && $record->isDirty('locale') && $this->isTaxonomy() && $record->termRecords()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['locale' => __('hata::content.entry.locale_has_records')]);
        }
    }

    public function contentType(): ContentType
    {
        return $this;
    }

    /**
     * Content's own lookup: published, dated, live, of a switched-on type.
     */
    public function isRecordPublic(Model $record): bool
    {
        return $this->isAvailable() && $record instanceof Entry && $record->isPublic();
    }

    /**
     * The record's public address in its language (`Entry::url()`), for "View on site" and the Address card; none
     * for a block type.
     */
    public function getPublicUrl(Model $record, ?string $locale = null): ?string
    {
        return $record instanceof Entry && $this->publicBase($record->locale) !== null ? $record->url() : null;
    }

    /**
     * The page size of the type's list and of a term's records.
     */
    public function publicPerPage(): int
    {
        return 12;
    }

    /**
     * A taxonomy has no list at its base: its terms are the lists.
     */
    public function hasPublicList(): bool
    {
        return ! $this->isTaxonomy();
    }

    /**
     * The type's public records: published, dated and live entries of its key.
     *
     * @return Builder<Model>
     */
    public function getPublicEloquentQuery(): Builder
    {
        /** @var Builder<Model> */
        return Entry::query()->ofType($this->key())->public();
    }

    /**
     * What the type's list at its base shows: every public record of the type, a tree's too (`ResourcePage` adds the
     * language and the order, newest first).
     *
     * @return Builder<Model>
     */
    public function getPublicListQuery(): Builder
    {
        return $this->getPublicEloquentQuery();
    }

    /**
     * On a term's page, the records filed under it of the types the taxonomy classifies that are switched on; none
     * on another type's record.
     *
     * @return Builder<Model>|null
     */
    public function getPublicRecordsQuery(Model $record): ?Builder
    {
        if (! $this->isTaxonomy() || ! $record instanceof Entry) {
            return null;
        }

        $types = array_filter(app(ContentTypes::class)->routable(), fn (ContentType $type): bool => in_array($type->key(), $this->taxonomyOf(), true));

        /** @var Builder<Model> */
        return PublicEntries::ofTypes($record->termRecords()->getQuery(), $types);
    }

    /**
     * The Heroicon of the type's menu item and list.
     */
    public function navigationIcon(): string
    {
        return 'document-text';
    }

    /**
     * Whether records of this type form a tree (a parent and a path of slugs).
     */
    abstract public function hierarchical(): bool;

    /**
     * The first address segment of this type in a language (e.g. `blog`), or null when its records sit
     * at the root of the address.
     */
    abstract public function base(string $locale): ?string;

    /**
     * Whether the type's records have public addresses. False for a block type (BlockType): the router, the
     * sitemap, the public lists and the content group of the admin menu leave it out.
     *
     * Only `BlockType` (it overrides this as final) and `HomeType` (drawn at `/` by the home chain, with a menu item of
     * its own) answer false. Do not override it in another type: the places that need a block type test
     * `instanceof BlockType` (`ContentTypes::blocks()`, the Blocks menu entry, the Placement card), so a plain type
     * answering false would leave the router and both halves of the admin menu, reachable by URL only. Make it a
     * `BlockType` instead.
     */
    public function routable(): bool
    {
        return true;
    }

    /**
     * What a record is for search engines: `Article`, `NewsArticle` or `BlogPosting` of schema.org, described from its
     * title, dates, image and description (`SiteSchema::article()`). Null (the default) describes nothing; another
     * type is a block of the site's own, in `publicMeta()` with `PageMeta::schema()`.
     */
    public function schemaType(): ?string
    {
        return null;
    }

    /**
     * Whether the form offers the theme's templates for the type (the Template select): a routable type's records
     * and the home's.
     */
    public function hasTemplates(): bool
    {
        return $this->routable();
    }

    /**
     * Whether the type's records may be deleted, trashed or restored at all. False (the home page's type) makes the
     * Gate refuse `delete`, `forceDelete` and `restore` on its entries for everyone, a super-admin too
     * (`HataServiceProvider`'s first `Gate::before`). In memory.
     */
    public function removesRecords(): bool
    {
        return true;
    }

    /**
     * The permission actions the type registers under its key (`<key>.<action>`), which the role matrix and
     * `hata:permissions-sync` read: `view`, `create`, `edit` and `delete` (`ContentTypes::ACTIONS`). A type that has
     * no use for one returns fewer, and answers `can()` for the missing ones itself (`HomeType`: `view` and `edit`).
     *
     * @return list<string>
     */
    public function permissionActions(): array
    {
        return ContentTypes::ACTIONS;
    }

    /**
     * Refuses a base that is not one segment in the slug format (PublicSlug::FORMAT), such as `blog/news`, `/blog` or
     * `Blog`: the content route would never match the addresses Entry::url() builds with it. The base is `base()`'s,
     * or, for a type that returns its own `publicAddress()`, that address's (the given one: built once by a caller that
     * checks many languages). The root (null; `''` in an address) and a language without pages pass.
     *
     * @throws InvalidArgumentException
     */
    public function assertValidBase(string $locale, ?PublicAddress $address = null): void
    {
        // a type that keeps Hata's address is held to its base() as written (`/blog` and `''` are mistakes, though the
        // address trims them); one with its own address to that address's bases
        $own = (new ReflectionMethod($this, 'publicAddress'))->getDeclaringClass()->getName() !== self::class;
        $base = $own ? ($address ?? $this->publicAddress())?->baseFor($locale) : $this->base($locale);
        $base = $own && $base === '' ? null : $base;

        if ($base !== null && preg_match(PublicSlug::FORMAT, $base) !== 1) {
            throw new InvalidArgumentException("The base [{$base}] of content type [{$this->key()}] in [{$locale}] is not a slug.");
        }
    }

    /**
     * The type's own fields, named as the type reads them (`phone`; the form keeps them in the JSON column that stores
     * them, `fields.phone` or, `shared()`, `shared.phone`). Plain fields go into Hata's cards ("Fields" in the main
     * column, "For all languages" in the side one); with any `Section`, `Tabs` (or other container) or `aside()` field
     * among them, the type lays its part of the form out itself (`form()`).
     *
     * @return list<Field|Container>
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * The editor of the body: a type returns it with the buttons it wants
     * (`return $editor->disableToolbarButtons(['table', 'video']);`). Every button by default. The buttons also decide
     * the markup a body may store: a save strips the markup of the others.
     */
    public function bodyEditor(RichEditor $editor): RichEditor
    {
        return $editor;
    }

    /**
     * The buttons of the body's editor, from `bodyEditor()`.
     *
     * @return list<string>
     */
    public function bodyButtons(): array
    {
        return $this->bodyEditor(RichEditor::make('body'))->allowedButtons();
    }

    /**
     * Whether the site cannot do without the type: it then has no switch in Site settings → Content types and
     * is always on.
     */
    public function required(): bool
    {
        return false;
    }

    /**
     * The template a record (a term) is drawn with, chosen in code: a key whose `templates/<key>.blade.php` the theme
     * in use has heads the record's chain (the home record's: `home/<key>.blade.php`, `HomeType`), before the template an editor chose
     * (code wins); a key the theme does not have, or a value that is not a key, is skipped. Unlike an editor's choice
     * it need not be offered in the theme's manifest. Null (the default) leaves the chain as it is. Gets the loaded
     * record: no query.
     */
    public function template(Model $record): ?string
    {
        return null;
    }

    /**
     * The keys of the types this type is a taxonomy of (`['posts']` for categories and tags). A type that names any
     * is a taxonomy: its records are terms, a record of a named type is filed under terms of its own language, and
     * the taxonomy is on while any of those types is.
     *
     * @return list<string>
     */
    public function taxonomyOf(): array
    {
        return [];
    }

    /**
     * Whether the admin list of the types this taxonomy belongs to has a filter by its terms. Return false to
     * leave the filter out (a taxonomy with thousands of terms, or one nobody filters by).
     */
    public function hasListFilter(): bool
    {
        return true;
    }

    public function isTaxonomy(): bool
    {
        return $this->taxonomyOf() !== [];
    }

    /**
     * Whether the type has a public list of its records at its base in a language: a routable type with a base and
     * `hasPublicList()` (never a taxonomy by default: its terms are the lists), never one at the root (pages).
     */
    public function hasList(string $locale): bool
    {
        return $this->hasPublicList() && ! in_array($this->publicBase($locale), [null, ''], true);
    }

    /**
     * The address of the type's public list in a language; null for a type without one.
     */
    public function listUrl(string $locale): ?string
    {
        if (! $this->hasList($locale)) {
            return null;
        }

        return app(ContentLocales::class)->route('content', ['path' => (string) $this->publicBase($locale)], $locale);
    }

    /**
     * The parts of the common form this type does not use: `body`, `image`, `publication` (status and date),
     * `author`, `excerpt` and `seo`. A part that is off leaves the form, and a save never writes it, so a stored
     * value stays as it is. A site's type returns the ones it wants gone (`['author', 'excerpt']`). The author is
     * chosen in the Publication card, so `author` needs `publication`: without it the author is not shown nor written.
     *
     * @return list<string>
     */
    protected function without(): array
    {
        return [];
    }

    /**
     * Whether a record of the type has a part of the common form (see `without()`). A term has only `excerpt` and
     * `seo`: it is a name, an address and a description, always published.
     */
    public function supports(string $feature): bool
    {
        if ($this->isTaxonomy() && ! in_array($feature, ['excerpt', 'seo'], true)) {
            return false;
        }

        return ! in_array($feature, $this->without(), true);
    }

    /**
     * The parts of the common form the admin list's search also looks in, next to the title and the slug:
     * `excerpt` is the only one (the body is too large for it). A site's type returns `['excerpt']`. A field of the
     * type's own is searched when it is declared `->searchable()`.
     *
     * @return list<string>
     */
    protected function searchable(): array
    {
        return [];
    }

    public function searchesExcerpt(): bool
    {
        return in_array('excerpt', $this->searchable(), true) && $this->supports('excerpt');
    }

    /**
     * The type's own fields whose values are kept in a record's search index.
     *
     * @return list<Field>
     */
    public function searchableFields(): array
    {
        return array_values(array_filter($this->valueFields(), fn (Field $field): bool => $field->isSearchable));
    }

    /**
     * The lines a type shares with every resource (its actions', its relations'). For a type Hata ships (`hata::`)
     * they are the site's (`hata_resources.<key>.*`), since only a site or a module gives it such.
     */
    public function translationKey(string $line): string
    {
        return $this->translationPrefix() === 'hata::' ? "hata_resources.{$this->key()}.{$line}" : parent::translationKey($line);
    }

    /**
     * One record's name, from `<group>.types.<key>.label`.
     */
    public function modelLabel(): string
    {
        return (string) __("{$this->translationGroup('content')}.types.{$this->key()}.label");
    }

    /**
     * The menu item, the list's heading and title, from `<group>.types.<key>.plural`.
     */
    public function pluralModelLabel(): string
    {
        return (string) __("{$this->translationGroup('content')}.types.{$this->key()}.plural");
    }

    /**
     * One line under the admin list's heading, from `<group>.types.<key>.description`.
     */
    public function description(): string
    {
        return __("{$this->translationGroup('content')}.types.{$this->key()}.description");
    }

    /**
     * The admin list's "Create" button, from `<group>.types.<key>.create` ("Create page").
     */
    public function createLabel(): string
    {
        return __("{$this->translationGroup('content')}.types.{$this->key()}.create");
    }

    /**
     * The heading of the form for a new record ("New page"), from `<group>.types.<key>.new`; the create label
     * when the type has no such line.
     */
    public function newLabel(): string
    {
        $key = "{$this->translationGroup('content')}.types.{$this->key()}.new";

        return Lang::has($key) ? __($key) : $this->createLabel();
    }

    public function perPage(): int
    {
        return 20;
    }

    /**
     * The address of the type's list in the admin (`admin.content.index`); a block type's is the Blocks page narrowed
     * to it. Every link to a type's list goes through here.
     *
     * @param  array<string, string>  $query  The list's own address parameters (`tab`, `q`, `locale`, `sort`, `dir`).
     */
    public function adminListUrl(array $query = []): string
    {
        return $this->getUrl('index', $query);
    }

    public function field(string $name): ?Field
    {
        return $this->walked()[2][$name] ?? null;
    }

    /**
     * Every field of `fields()`, walked out of its containers, in order, and the first of each name: built once per
     * instance and interface language (a type is a singleton of the registry, and `fields()` is code; a label or an
     * option a type translates as it builds its fields follows the language). Read by `field()`, `valueFields()` and
     * `localFormFields()`, which only read them: `form()` builds fresh copies, as it renames them (`mappedField()`).
     *
     * @return array{0: string, 1: list<Field>, 2: array<string, Field>}
     */
    private function walked(): array
    {
        $locale = app()->getLocale();

        if ($this->walked === null || $this->walked[0] !== $locale) {
            $fields = Schema::fields($this->fields());
            $byName = [];

            foreach ($fields as $field) {
                $byName[$field->name] ??= $field;
            }

            $this->walked = [$locale, $fields, $byName];
        }

        return $this->walked;
    }

    /**
     * The fields that hold a value (`Field::holdsValue()`): every field but a `Placeholder`. The form's state, validation,
     * the writer, the search index, a translation's copy and the public values read these, never `fields()`.
     *
     * @return list<Field>
     */
    public function valueFields(): array
    {
        return array_values(array_filter($this->walked()[1], fn (Field $field): bool => $field->holdsValue()));
    }

    /**
     * Fields whose value is the same in every language of a record group.
     *
     * @return list<Field>
     */
    public function sharedFields(): array
    {
        return array_values(array_filter($this->valueFields(), fn (Field $field): bool => $field->isShared));
    }

    /**
     * Fields whose value belongs to each translation.
     *
     * @return list<Field>
     */
    public function localFields(): array
    {
        return array_values(array_filter($this->valueFields(), fn (Field $field): bool => ! $field->isShared));
    }

    /**
     * The fields the form draws in the record's own card: the local fields and the `Placeholder`s, in their order.
     *
     * @return list<Field>
     */
    public function localFormFields(): array
    {
        return array_values(array_filter($this->walked()[1], fn (Field $field): bool => ! $field->isShared));
    }

    /**
     * The heading of the form of a new record ("New page").
     */
    public function newRecordHeading(): string
    {
        return $this->newLabel();
    }

    /**
     * The form, laid out as content's: in the main column the record's card (title, body, excerpt), the type's own
     * fields (`fields()` whose values belong to each translation, named `fields.<name>`) and SEO; in the side column a
     * card of terms per taxonomy, the fields for all languages (`shared()`, named `shared.<name>`), the image and the
     * attributes (parent, template). The Publication (with the author), language and Address cards are the resource
     * form's own. Each part is there only when the type `supports()` it. A type whose `fields()` holds a container or
     * an `aside()` field lays its part out itself (`ownsLayout()`): its top-level items go, in order, into the main
     * column after the body and excerpt and before SEO, those sent `aside()` into the side column after the terms,
     * with no "Fields" or "For all languages" card. A type may also return its own array (reorder, sections, tabs),
     * naming its fields `fields.<name>` and `shared.<name>` itself.
     *
     * @return list<Field|Container>
     */
    public function form(): array
    {
        // a new record's slug follows its title in the browser (`followSlug()`), until the editor types one
        $main = [TextInput::make('title')->label('hata::content.form.title')->required()->rules(['max:255'])->afterStateUpdatedJs('followSlug($state)')];

        if ($this->supports('body')) {
            $main[] = $this->bodyEditor(RichEditor::make('body')->label('hata::content.form.body'));
        }

        if ($this->supports('excerpt')) {
            $main[] = Textarea::make('excerpt')->label('hata::content.form.excerpt')->helperText('hata::content.form.excerpt_hint')->rules(['max:1000']);
        }

        // the type's components, built once for the whole form
        $fields = $this->fields();
        $owned = $this->ownsLayout($fields) ? $this->mappedComponents($fields) : null;

        if ($owned !== null) {
            $main = [...$main, ...array_filter($owned, fn (Field|Container $item): bool => ! Schema::isAside($item))];
        } elseif (($own = $this->mappedFields(false, $fields)) !== []) {
            $main[] = Section::make('hata::content.form.fields_card')->schema($own);
        }

        if ($this->supports('seo')) {
            $main[] = Section::make('hata::content.form.seo.title')->description('hata::content.form.seo.description')->schema([
                SeoPreview::make()->description('seo_description', $this->supports('excerpt') ? 'excerpt' : null),
                TextInput::make('seo_title')->label('hata::content.form.seo.meta_title')->placeholder('hata::content.form.seo.meta_title_placeholder')->rules(['max:255']),
                Textarea::make('seo_description')->label('hata::content.form.seo.meta_description')->placeholder('hata::content.form.seo.meta_description_placeholder')->rules(['max:500']),
            ]);
        }

        $side = [];

        foreach (app(ContentTypes::class)->taxonomiesOf($this->key()) as $taxonomy) {
            $side[] = Section::make("{$taxonomy->translationGroup('content')}.types.{$taxonomy->key()}.plural")->schema([
                Terms::make($taxonomy)->label(false)->visible(fn (): bool => app(ContentTypes::class)->isActive($taxonomy->key())),
            ])->aside();
        }

        if ($owned !== null) {
            $side = [...$side, ...array_filter($owned, fn (Field|Container $item): bool => Schema::isAside($item))];
        } elseif (($shared = $this->mappedFields(true, $fields)) !== []) {
            $side[] = Section::make('hata::content.form.shared.title')->description('hata::content.form.shared.description')->schema($shared)->aside();
        }

        if ($this->supports('image')) {
            $side[] = Section::make('hata::content.form.image.title')->schema([
                MediaFile::make('image_id')->accept('image')->label('hata::content.form.image.title')->helperText('hata::content.form.image.hint'),
            ])->aside();
        }

        $attributes = [];

        if ($this->hierarchical()) {
            $attributes[] = Select::make('parent_id')
                ->relationship('parent', 'title')
                ->label('hata::content.form.parent')
                ->placeholder('hata::content.form.no_parent')
                ->modifyQueryUsing(fn (Builder $query, ?Model $record) => $this->narrowParents($query, $record));
        }

        if ($this->hasTemplates()) {
            $attributes[] = $this->templateSelect();
        }

        if ($attributes !== []) {
            $side[] = Section::make('hata::content.form.attributes')->schema($attributes)->aside();
        }

        return [...$main, ...$side];
    }

    /**
     * Whether the type lays its own fields out itself: `fields()` holds a container (`Section`, `Tabs`, …) or a field
     * sent `aside()`. Otherwise Hata draws them in its "Fields" and "For all languages" cards, as before.
     *
     * @param  list<Field|Container>|null  $fields  The type's `fields()` when the caller already built them.
     */
    public function ownsLayout(?array $fields = null): bool
    {
        $fields ??= $this->fields();

        return Schema::hasContainer($fields) || array_any($fields, fn (Field|Container $item): bool => $item instanceof Field && $item->isAside);
    }

    /**
     * The list's columns: the title (the image's thumbnail and the public address with it;
     * indented by depth in a tree, the translations under it), the author (unless the type drops it) and the last
     * change. The status, the terms of the type's taxonomies, a term's number of records and the day a trashed record
     * goes for good are registry entries (`content.*`, `content.@records`, `content.@taxonomies`). Read once, when the
     * type registers: no query.
     *
     * @return list<Column|Component>
     */
    public function table(): array
    {
        return [
            EntryTitleColumn::make('title')->forType($this)->label('hata::content.list.columns.title')->sortable(),
            ...($this->supports('author') ? [TextColumn::make('author.name')->label('hata::content.list.columns.author')->visibleFrom('2xl')] : []),
            EntryDateColumn::forList(),
            TextColumn::make('updated_at')->label('hata::content.list.columns.updated')->date()->sortable()->visibleFrom('2xl'),
        ];
    }

    /**
     * A tree type opens in tree order (`RecordTree`); any other newest first by the `date` column (published on, else
     * made on), as the content list always did, also when a site's `table()` leaves out the `date` column
     * (`applyDefaultSort()`).
     *
     * @return array{string, 'asc'|'desc'}
     */
    public function defaultSort(): array
    {
        return ['date', 'desc'];
    }

    /**
     * The `date` order on the record's own columns, for a list whose table leaves out the `date` column.
     */
    public function applyDefaultSort(Builder $query, string $direction): void
    {
        $model = $query->getModel();

        $query->orderBy(new ColumnsSql('coalesce(%s, %s)', [$model->qualifyColumn('published_at'), $model->qualifyColumn('created_at')]), $direction);
    }

    /**
     * The columns the list reads (`Resource::getTableSelect()`): what a row, its chips, its links and the columns
     * draw, the JSON values a site's column may read, never the body, the excerpt, the SEO texts or the search index.
     *
     * @return list<string>
     */
    public function getTableSelect(): array
    {
        return [
            'id', 'entry_group_id', 'type', 'locale', 'parent_id', 'author_id', 'image_id', 'title', 'slug', 'path',
            'template', 'status', 'published_at', 'fields', 'shared', 'created_at', 'updated_at', 'deleted_at',
        ];
    }

    /**
     * Before records go for good: the groups of translations the purge leaves empty go after it, with their usages and
     * placements (one query, one more for an emptied group).
     */
    public function purging(array $keys): ?Closure
    {
        $groups = Entry::onlyTrashed()->whereKey($keys)->distinct()->pluck('entry_group_id')->all();
        $groups = array_values(array_map(intval(...), $groups));

        return fn () => EntryGroup::deleteEmptied($groups);
    }

    /**
     * The type's own fields (`fields()`) for the form, each named after the JSON column that stores it (`mappedField()`),
     * those of one column: `shared()` ones or the others. The `Placeholder`s go with the fields of each translation.
     *
     * @param  list<Field|Container>  $components  The type's `fields()`.
     * @return list<Field>
     */
    private function mappedFields(bool $shared, array $components): array
    {
        $aliases = $this->stateAliases($components);
        $fields = [];

        foreach (Schema::fields($components) as $field) {
            if ($field->isShared === $shared) {
                $fields[] = $this->mappedField($field, $aliases);
            }
        }

        return $fields;
    }

    /**
     * The type's own components as it laid them out, each field renamed as `mappedField()` does and each container a
     * copy around them, carrying the aliases of `$get` (`stateAliases()`) where it reads the state in the browser.
     *
     * @param  list<Field|Container>  $fields  The type's `fields()`.
     * @return list<Field|Container>
     */
    private function mappedComponents(array $fields): array
    {
        $aliases = $this->stateAliases($fields);
        $components = Schema::map($fields, fn (Field $field): Field => $this->mappedField($field, $aliases));

        foreach (Schema::containers($components) as $container) {
            // a container whose own `visibleJs()` reads the state (a `Section`'s) reads it as the fields do
            if (method_exists($container, 'stateAliases')) {
                $container->stateAliases($aliases);
            }
        }

        return $components;
    }

    /**
     * A field of the type for the form, named after the JSON column that stores it: `shared.<name>` for a `shared()`
     * one, else `fields.<name>`, labelled as content's fields are (`hata_content.fields.<name>`, else Hata's
     * `content.fields.<name>`), and reading the type's own fields by the names it declares them in `$get`/`$set`
     * (`StatePath`).
     *
     * @param  array<string, string>  $aliases
     */
    private function mappedField(Field $field, array $aliases): Field
    {
        $copy = $field->renamed(($field->isShared ? 'shared.' : 'fields.').$field->name)->stateAliases($aliases);

        if (! $copy instanceof Placeholder) {
            $site = "hata_content.fields.{$field->name}";
            $copy->labelKey ??= Lang::has($site) ? $site : "hata::content.fields.{$field->name}";
        }

        return $copy;
    }

    /**
     * The first segments `$get`/`$set` read in the type's own JSON columns: each own value field's name and its
     * column (`['phone' => 'fields', 'price' => 'shared']`).
     *
     * @param  list<Field|Container>  $components  The type's `fields()`.
     * @return array<string, string>
     */
    private function stateAliases(array $components): array
    {
        $aliases = [];

        foreach (Schema::fields($components) as $field) {
            if ($field->holdsValue()) {
                $aliases[$field->name] = $field->isShared ? 'shared' : 'fields';
            }
        }

        return $aliases;
    }

    /**
     * A parent is a record of the type, in the record's language, and never the record or one of its descendants.
     *
     * @param  Builder<Model>  $query
     */
    private function narrowParents(Builder $query, ?Model $record): void
    {
        $query->where($query->qualifyColumn('type'), $this->key());

        $path = $record?->getRawOriginal('path');

        if ($record !== null && $record->getRawOriginal('locale') === $record->getAttribute('locale') && is_string($path) && $path !== '') {
            $query->where($query->qualifyColumn('path'), 'not like', str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $path).'/%');
        }
    }

    /**
     * The templates the Template select offers, key => label: those the theme in use offers for the type in its
     * manifest (`templates`), read without running the theme's code. `HomeType` lists its `home/` folder instead.
     *
     * @return array<string, string>
     */
    protected function templateOptions(): array
    {
        $options = [];

        foreach (app(Themes::class)->current()?->templatesFor($this->key()) ?? [] as $key => $label) {
            // a numeric key ('2024') is an int array key
            $options[(string) $key] = $label;
        }

        return $options;
    }

    /**
     * The Template select: "Default", then the templates the theme in use offers for the type (templateOptions()), and
     * a template the record holds that the theme lacks, labelled so and kept on Save. Shown while there is anything to
     * choose or keep.
     */
    private function templateSelect(): Select
    {
        $options = $this->templateOptions();

        return Select::make('template')
            ->label('hata::content.form.template')
            ->placeholder('hata::content.form.template_default')
            ->helperText('hata::content.form.template_hint')
            ->options($options)
            // the kept value (the record's, or a new translation's source's) the theme lacks stays offered and accepted
            ->getOptionLabelUsing(fn (string $value, ?Model $record, ?FormContext $context): ?string => $value === (string) ($record ?? $context?->source)?->getAttribute('template')
                ? (string) __('hata::content.form.template_missing', ['key' => $value])
                : null)
            ->visible(fn (?Model $record, ?FormContext $context): bool => $options !== [] || filled(($record ?? $context?->source)?->getAttribute('template')));
    }
}
