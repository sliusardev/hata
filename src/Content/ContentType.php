<?php

namespace Hata\Content;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\RichEditor;
use Hata\Models\Entry;
use Hata\Rules\EntrySlug;
use Hata\Support\Admin\ContentWidth;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;

/**
 * One kind of content: its address segment, permission group, extra fields and tree shape.
 */
abstract class ContentType
{
    /**
     * The stored `entries.type`, the admin address segment and the permission group.
     */
    abstract public function key(): string;

    abstract public function icon(): string;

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
     * Only `BlockType` answers false (it overrides this as final). Do not override it in another type: the places that
     * need a block type test `instanceof BlockType` (`ContentTypes::blocks()`, the Blocks menu entry, the Placement
     * card), so a plain type answering false would leave the router and both halves of the admin menu, reachable
     * by URL only. Make it a `BlockType` instead.
     */
    public function routable(): bool
    {
        return true;
    }

    /**
     * Refuses a base that is not one segment in the slug format (EntrySlug::FORMAT), such as `blog/news`, `/blog` or
     * `Blog`: the content route would never match the addresses Entry::url() builds with it. Null (the root) passes.
     *
     * @throws InvalidArgumentException
     */
    public function assertValidBase(string $locale): void
    {
        $base = $this->base($locale);

        if ($base !== null && preg_match(EntrySlug::FORMAT, $base) !== 1) {
            throw new InvalidArgumentException("The base [{$base}] of content type [{$this->key()}] in [{$locale}] is not a slug.");
        }
    }

    /**
     * @return list<Field>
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
     * The template a record (a term, the chosen home record) is drawn with, chosen in code: a key whose
     * `templates/<key>.blade.php` the theme in use has heads the record's chain, before the template an editor chose
     * (code wins); a key the theme does not have, or a value that is not a key, is skipped. Unlike an editor's choice
     * it need not be offered in the theme's manifest. Null (the default) leaves the chain as it is. Gets the loaded
     * record: no query.
     */
    public function template(Entry $entry): ?string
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
     * Whether the type has a public list of its records at its base in a language: a routable type with a base,
     * never a taxonomy (its terms are the lists) and never one at the root (pages).
     */
    public function hasList(string $locale): bool
    {
        return $this->routable() && ! $this->isTaxonomy() && trim((string) $this->base($locale), '/') !== '';
    }

    /**
     * The address of the type's public list in a language; null for a type without one.
     */
    public function listUrl(string $locale): ?string
    {
        if (! $this->hasList($locale)) {
            return null;
        }

        return app(ContentLocales::class)->route('content', ['path' => trim((string) $this->base($locale), '/')], $locale);
    }

    /**
     * The parts of the common form this type does not use: `body`, `image`, `publication` (status and date),
     * `author`, `excerpt` and `seo`. A part that is off leaves the form, and a save never writes it, so a stored
     * value stays as it is. A site's type returns the ones it wants gone (`['author', 'excerpt']`).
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
     * Where the type's translations live: empty for a site's type (`hata_content.types.<key>.*` and
     * `hata_permissions.php` in the site's own lang files), a module's namespace (`shop::`) for a module's type,
     * `hata::` for the types Hata ships.
     */
    public function translationPrefix(): string
    {
        return '';
    }

    /**
     * The translation group of one of the type's files (`content`, `permissions`): the site's `hata_<file>` when
     * the prefix is empty, else the prefixed file (`hata::content`, `shop::permissions`).
     */
    public function translationGroup(string $file): string
    {
        $prefix = $this->translationPrefix();

        return $prefix === '' ? "hata_{$file}" : $prefix.$file;
    }

    public function label(): string
    {
        return __("{$this->translationGroup('content')}.types.{$this->key()}.label");
    }

    public function pluralLabel(): string
    {
        return __("{$this->translationGroup('content')}.types.{$this->key()}.plural");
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

    /**
     * The width of the type's admin pages (its list, create and edit): `'full'` or a size (`'3xl'`, `'4xl'`, `'5xl'`,
     * `'6xl'`, `'7xl'`, `'screen-2xl'`). Null takes the panel's (`hata.panel.max_content_width`), else the page's own:
     * its list full, its form `7xl`.
     */
    public function maxContentWidth(): ?string
    {
        return null;
    }

    /**
     * The alignment of the type's admin pages (its list, create and edit): `'left'` or `'center'`. Null takes the
     * panel's (`hata.panel.content_alignment`, left by default).
     */
    public function contentAlignment(): ?string
    {
        return null;
    }

    /**
     * The resolved width and alignment of one of the type's admin pages, for `<x-hata::admin.content>`; `$natural` is
     * that page's own width (`full` for a list). A block type's forms keep the toggle's choice under `blocks`, the
     * Blocks list's section, so the list and its forms share it.
     */
    final public function contentWidth(string $natural = 'full'): ContentWidth
    {
        return ContentWidth::resolve($this instanceof BlockType ? 'blocks' : 'content.'.$this->key(), $this->maxContentWidth(), $this->contentAlignment(), $natural, "The content type [{$this->key()}]");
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
        return route('admin.content.index', ['type' => $this->key(), ...$query]);
    }

    public function permission(string $action): string
    {
        return "{$this->key()}.{$action}";
    }

    public function field(string $name): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * The fields that hold a value (`Field::holdsValue()`): every field but a `Placeholder`. The form's state, validation,
     * the writer, the search index, a translation's copy and the public values read these, never `fields()`.
     *
     * @return list<Field>
     */
    public function valueFields(): array
    {
        return array_values(array_filter($this->fields(), fn (Field $field): bool => $field->holdsValue()));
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
        return array_values(array_filter($this->fields(), fn (Field $field): bool => ! $field->isShared));
    }
}
