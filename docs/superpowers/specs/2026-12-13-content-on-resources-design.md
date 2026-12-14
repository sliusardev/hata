# Content types on the resource engine (release 6a) — design

Date: 2026-12-13. Target: v0.20.0. Branch: `content-on-resources`. Roadmap item 6, first half (6b: owners of
top-level addresses and content's public side on the resource address engine).

## Intent

Hata has two engines for the same job. Resources (users, roles, a site's own models) run on `Resource`,
`ResourceListPage`, `ResourceFormPage`, `SaveRecord` and the resource actions: translations, publishing, trash,
public pages, search, form core, table core, registries. Content types run on a parallel, older stack:
`EntryListPage`, `EntryFormPage`, `EntryEditPage`, `ListsEntries`, `EntryForm`, `EntryListQuery`, `EntryWriter`,
`CreateEntry`, `UpdateEntry`, the content actions and their partials (about 2 000 lines of admin code plus the
actions). Each feature gets built twice, and they drift.

The owner's rule is "one shared thing for everything" ([everything on shared API]): every admin screen on Hata's
own Resource/Page/Form API, a missing piece becomes a generic feature. Content types are a product of their own
(sections without a migration, taxonomies, blocks, menus, the home page) and stay one: a site still writes a small
`ContentType` class with `fields()`. What changes is underneath: **a content type is a ready-made resource over the
`entries` table**, drawn and saved by the resource engine.

Success: a content type's list and form are `ResourceListPage` and `ResourceFormPage`; every write goes through
the resource actions; the `Entry*` admin pages and content's write actions are gone; a content type can use every
resource hook (columns, filters, record actions, form cards, `saving()`, `deletionDenial()` …); the editor sees the
same content admin as today (nothing they rely on is lost).

## Goals

1. `Hata\Content\ContentType extends Hata\Resources\Resource`. Model `Entry`, query narrowed to the type. A site's
   type class stays small: `key()`, `navigationIcon()`, `hierarchical()`, `base()`, `fields()`, `without()`.
2. `Entry` fits the resource storage contract (approach B, below): translations, publishing, trash and search on
   the resource concerns; shared values in a per-row JSON column synced as resources sync theirs.
3. The content admin (list, create, edit) runs on the resource pages, at the same addresses
   (`<admin>/content/<key>…`, route names `admin.content.index|create|edit`). The route parameter `type` becomes
   `resource` and the record's `entry` becomes `record`: the paths do not change, only the code that names the
   parameters (every link is built with `getUrl()`).
4. Every content feature the resource engine lacks becomes a **generic resource feature** (any resource may use
   it), except what is content by nature (types switched on/off in Site settings, taxonomies as content types).
5. Every write goes through `SaveRecord`, `DeleteRecord`, `ForceDeleteRecord`, `RestoreRecord`,
   `SetRecordStatus`, `LinkTranslation`, `UnlinkTranslation`, `EmptyRecordTrash`, `PruneRecordTrash`.
6. No extra cost per request: a list and a form cost no more queries than today's content pages, a list costs the
   same for 1 and 20 rows (`AssertsListQueries` keeps holding).

## Non-goals

- **Blocks' own pages are not touched** (owner, 2026-12-13): `BlockListPage`, `BlockPositionsPage`, the
  `block_placements` table, `ListsEntries` as far as the Blocks list uses it, and the content actions only the
  Blocks pages still call stay as they are until roadmap item 7. A block type's *form* does move (a `BlockType` is
  a `ContentType`, so it becomes a resource with the rest).
- **The public side is not touched**: `ContentRouter`, `ContentSource`, `EntryPaths`' path building, `entry_redirects`,
  the sitemap, `HomePage`'s lookup, themes' content views. They move onto the resource address engine in 6b,
  together with top-level addresses owned by any source.
- `entry_groups` is not dropped (blocks, the home page and menu links point at it). Dropping it is approach C,
  for item 7 or later.
- Content types in panels other than the admin.
- No new editor-facing features beyond what generalizing needs.

## Anti-goals

- A content editor loses something they use today: the tree order, the "All languages" list, moving a record to
  another language, the author, the template, terms, the placement card, the language card with Choose/Create/Copy,
  read-only trashed records, the subtree going to the trash with its page.
- A list or form gets slower or adds per-row queries.
- Two implementations of one behaviour kept "for now" without a removal point. The one allowed is the address seam
  (below), removed in 6b.
- A site's resource changes behaviour silently. Where a generic feature changes an existing resource's behaviour
  (the tree trash, the "All languages" default), it is stated in the spec and the release notes.

## Constraints

- Shipped migrations are never edited (decision 71): every storage change is a new migration, with its data move.
- No compatibility shims before real sites exist ([no compatibility before real sites]): the content type API may
  change, the demo's types are updated in the same release.
- Site-facing names follow Filament ([filament-like names]).
- Flux free only. Translations in `en` and `uk` in the same change.
- Specs and decisions updated in the same commits (content, resources, admin-extensions, blocks where its form
  moves, languages, package; decisions 57–70 and 84–87 marked where superseded, a new decision added).

## Approaches

Considered three ways to put content on the resource engine; the difference is how content keeps its translations.

- **A. A pluggable translation store in the engine.** The tables stay; the engine talks to a group through an
  interface with two implementations (a column in the row for resources, `entry_groups.shared` for content).
  No data move, but two implementations forever, and every translation feature is written twice. Against the
  point of the project.
- **B. `Entry` fits the resource storage contract (chosen by the owner, 2026-12-13).** Two small engine settings:
  the group column may be named by the model (`entry_group_id`), and a new group is made by a model hook (content
  inserts an `entry_groups` anchor row). Shared values move from `entry_groups.shared` to a new per-row JSON column
  `entries.shared`, synced by the one `UPDATE … WHERE group = ?` resources use. Fields in a JSON column become a
  generic form feature. One engine; costs a data migration and work on `Entry`.
- **C. Move to a ULID `translation_group` column and drop `entry_groups`.** Cleanest, but rewrites the blocks'
  placements, the home page and stored menu links. Ruled out for 6a by the owner's "blocks untouched"; possible later.

## Design

### 1. Storage

New migration (`entries_on_resource_contract`):

- `entries.shared` JSON, nullable. Each row gets its group's `entry_groups.shared`; then `entry_groups.shared` is
  dropped. `entry_groups` keeps `id`, `type`, timestamps: the anchor for `block_placements`, the home page and menu
  links.
- Media usages recorded on an `EntryGroup` (shared media fields) move to every live and trashed entry of the group
  (`usable_type = entry`), then the group rows are deleted. After this, nothing records usages on a group.
- No other column changes: `entries` already has `locale`, `status`, `published_at`, `deleted_at`, `slug`, `path`,
  `search_index`, `fields`, `template`, `author_id`, `parent_id`.
- `down()` moves the values back.

`Entry`:

- uses `Hata\Resources\Concerns\Translatable`, `Publishable`, `Searchable` (or what replaces its own search-index
  code), `SoftDeletes` (already), `UsesMediaAsResource` where it fits.
- **Group column seam (generic):** `Translatable` reads the group column from the model
  (`translationGroupColumn()`, default `translation_group`; `Entry` returns `entry_group_id`) and makes a new group
  through `newTranslationGroup(): string|int` (default a ULID; `Entry` inserts an `entry_groups` row of its type and
  returns its id). `groupRecords()`, `LinkTranslation`, `UnlinkTranslation`, the shared-values sync, the group
  locks and `ResourceTranslations::load()` use the column the model names. An unlinked entry gets a new anchor row;
  an anchor row left without entries is deleted in the same transaction (as `UnlinkTranslation` does today).
- **Group touched (generic hook):** `touchTranslationGroup($group)` on the model, called by `LinkTranslation`,
  `UnlinkTranslation` and a translation joining a group (no-op by default). `Entry` bumps `entry_groups.updated_at`,
  which the sitemap's Last-Modified reads today (`Sitemap`), so the public side keeps working unchanged.
- `fields` and `shared` cast to arrays. `Entry::fieldValue()`, `displayFields()`, `blankFor()`, `copyFor()` read
  `shared` instead of the group's JSON. Public code keeps working through those methods.
- The existing relations (`parent`, `children`, `author`, `image`, `terms`, `termRecords`) stay.

### 2. Fields stored in a JSON column (generic form feature)

A form field may live in a JSON column of the model: its name is `column.key` (`fields.gallery`,
`shared.gallery`), as Filament addresses JSON attributes; the model casts the column to `array`. `ResourceForm`'s
`stateFor()` reads the nested value, `dehydrate()` writes it back by merging into the column's array (keys the form
does not declare are kept), rules and errors are keyed `data.fields.gallery`. Usable by any resource (a site's
`products.specs` JSON).

`ContentType` maps its bare `fields()` names: a `shared()` field to `shared.<name>`, the others to `fields.<name>`.
`shared()` on a field of a `Translatable` model whose storage is a JSON column means the whole column is shared
(my call): the engine maps a field to its column (`shared.gallery` → `shared`) and its shared sync, change
detection (`wasChanged('shared')`), the copy a translator without `edit` takes from the source (`takesShared`) and
`LinkTranslation`'s copy all work on the column; media usages and the search index follow the declared fields
inside it. Keys a type no longer declares stay in the column and travel with it (nothing is lost by removing a field
from code). A type cannot have a shared field in
`fields` or a local one in `shared` (refused when the type registers).

### 3. The class

```php
abstract class ContentType extends Resource
{
    protected static string $model = Entry::class;

    // key() overrides Resource::key() (concrete there): every type returns its own; the kit's types and the
    // generator write it. It cannot be redeclared abstract (PHP refuses), so a type without it fails a
    // registration check instead.
    abstract public function hierarchical(): bool;
    abstract public function base(string $locale): ?string;

    public function fields(): array { return []; }   // the type's extra fields, as today
    protected function without(): array { return []; }

    public function form(): array    // default: the common parts (per supports()) + the mapped fields()
    public function table(): array   // default: the content columns
    public function getEloquentQuery(): Builder      // Entry::query()->ofType($this->key())
}
```

- **Names follow Resource (Filament):** `label()` → `modelLabel()`, `pluralLabel()` → `pluralModelLabel()`,
  `icon()` → `navigationIcon()`. The old names are removed. The translation lines stay where they are
  (`translationGroup('content')…types.<key>.*`). `description()`, `createLabel()`, `newLabel()` stay as the content
  list's and form's own texts. `hata:content-type`, the kit's types, the demo's types and the theme guide follow.
- **`form()` and `table()` are overridable.** By default `form()` returns the common parts the type supports
  (title, address, body, excerpt, image, SEO, parent, template, terms per taxonomy) and then the mapped `fields()`;
  a type may return its own array (reorder, add sections, tabs). `fields()` stays the short way most types use.
- **Hooks:** every `Resource` hook is open to a type: `saving()`, `saved()`, `deleting()`, `deletionDenial()`,
  `filters()`, `recordActions()`, `defaultSort()`, `perPage()`, `maxContentWidth()`, `can()`. Existing content
  methods that duplicate a resource one (`perPage`, `maxContentWidth`, `contentAlignment`, `permission`, `template`)
  become the resource one. `template(Entry $entry)` becomes `template(Model $record)` (the resource signature; a
  narrower parameter is a fatal error); its callers typed on `Entry` change.
- **One registry, a kind per resource (my call).** `ContentTypes` stays the content-facing registry (active list,
  routable, blocks, the Site settings switch), and `ContentTypes::register()` also registers the type in
  `Resources` with the kind `content` (`Hata\Resources\ResourceKind`: `Site`, `Core`, `Content`; today's
  `static::$core` becomes the kind). Every place that resolves a resource by key (`ResourceFormPage::mount()`, the
  translation picker, permission sync, registries, `panelsOf()`) finds a type there; `routeName()` and `getUrl()`
  switch on the kind (one `match`, no second lookup path). `Resources::pattern()` keeps listing only the site kind;
  the content routes use `ContentTypes::pattern()`. `ContentTypes::active()`, `routable()`,
  `blocks()` and the Site settings switch are unchanged.

### 4. Admin: routes, menu, permissions, extension targets

A content type is a third kind of resource next to a site's and a core one:

| | Site resource | Core resource | Content type |
|---|---|---|---|
| Address | `<admin>/resources/<key>` | `<admin>/<key>` | `<admin>/content/<key>` |
| Routes | `admin.resources.*` | `admin.<key>.*` | `admin.content.index\|create\|edit` (`{resource}` constrained by `ContentTypes::pattern()`, `{record}`) |
| Menu | Data group | Hata's item | the Content group, as today |
| Permissions | `<key>.*` registered | Hata's | `<key>.*`, registered by `ContentTypes::register()` as today |
| Labels | `hata_resources.<key>.*` | Hata's | `translationGroup('content')…types.<key>.*`, as today |
| Extension targets | `resources.<key>`, `resources.*` | the same | `content.<key>`, `content.*`, and the groups `content.@records`, `content.@taxonomies`, `content.@blocks` as today |
| Switched off | never | never | `ContentTypes::active()`: no menu item, 404 pages (today's behaviour) |
| Panels | listed by a panel | admin only | admin only |

- A resource names its extension targets through one method (`Resource::targets()`: `['resources.<key>',
  'resources.*']` by default, the content ones for a type), read by the list, the form and the registries; the
  current single `target()` stays the specific one.
- **Availability (generic hook):** `Resource::isAvailable(): bool` (true by default). False hides the menu item and
  answers 404 on the resource's pages and actions. A content type returns `ContentTypes::active()`'s answer.
- A block type's list keeps redirecting to the Blocks page; its create/edit forms are the resource form.
- `getPages()` replacements work for a content type as for any resource.
- Every link to a content page is built with `getUrl()` (callers that use `route('admin.content.edit', [$type, $entry])`
  are changed).

### 5. Generic features the engine gains

Each one is a resource feature, documented in the resources spec, used by content and open to any site resource.

| Feature | Today in content | Generic form |
|---|---|---|
| Tree order in the list | `EntryListQuery::sort('tree')`, indentation by depth on All with no search, "Tree order" button | A resource whose records form a tree (`Resource::treeRelation(): ?string`, by default the `nestedIn()` relation of `publicAddress()`, a content type returns `parent` when `hierarchical()`) gets the tree sort, the default order, indentation and the button |
| The tree in the trash | `TrashEntry` trashes the subtree, restore brings parents first, confirmations count descendants | The same for every tree resource (**changes today's resources**: a trashed parent used to leave its children live; stated in the spec and release notes) |
| Moving a record to another language | the language select on the edit form, decision 63 | `Translatable` resources: a saved record may change language (to one its group lacks), its parent mapped and its slug made free; refused while records are filed under it in its language, as today |
| Author | `author_id`, the Author select in the Publication card, `EntryAuthors` (who may be one) | `Hata\Resources\Concerns\HasAuthor` (model) + `$table->authored()`: the Publication card shows Author; the list's Author column; copy and translation rules as content's |
| Editor-chosen template | `template` column, the Template select (the theme's templates for the type, a missing one kept) | `Hata\Resources\Concerns\HasTemplate` + `$table->templated()`: a Template select in the side column for a resource with public pages (or a content type); code's `template()` still wins |
| Terms | the Terms card, a select per taxonomy, a name typed creates a term | Content by nature (taxonomies are content types): a `Terms` form field (`Hata\Forms\Components\Terms::make($taxonomy)`), on the shared form core, drawn in the side column; its list column and filters stay registry entries on `content.@taxonomies` |
| Block placement card | `HasBlockPlacement` on the entry form | A form card registered by Hata on `content.@blocks` (`Hata::formCards()`), saved through the card's own save inside `SaveRecord`'s transaction; the placement data is unchanged |
| "All languages" list by default, the language remembered in the session | `content.list_locale` | The resource list's language select and its session key (`resources.<key>.locale`) already exist; content's default, "All languages" until a language is chosen, becomes the rule for every `Translatable` resource (**changes today's resources**, whose lists open in one language: stated in the spec and release notes). The session key becomes `<target>.locale` for both kinds |
| Home page | can't be trashed while chosen, a badge | `deletionDenial()` of the pages type and a form card / header badge through registries |
| Body | `<x-hata::admin.rich-text>`, `bodyEditor()`, `bodyButtons()` | `RichEditor::make('body')` in `form()`; `bodyEditor()` stays as the type's way to configure it; the sanitizer is the form field's (decision 95) |

### 6. The address seam (until 6b)

Content's addresses stay on `EntryPaths` in 6a: a null base (pages at the root), the per-type unique index, the
redirects. `SaveRecord` writes the address through one seam: `Resource::addressWriter(): ?RecordAddress`
(`ResourcePaths` for a resource with `publicAddress()`, `EntryPaths` for a content type, null for neither). Both
implement lock-for-save, the slug checks and the path build that `SaveRecord` calls today. The Address card is the
shared one; its prefix comes from the writer. This is the one duplicate the release allows; 6b removes it.

### 7. What goes away

`EntryListPage`, `EntryFormPage`, `EntryEditPage`, `EntryForm`, `EntryListQuery` (its tree and counts logic moves
into the resource list), `CreateEntry`, `UpdateEntry`, `EntryWriter` (its body, terms and usages parts move into the
field / `SaveRecord`), `SetEntryStatus`, `LinkTranslations`, `UnlinkTranslation` (content's),
the `livewire/admin/content/*` views and `partials/admin/content/entry-form`. The translation picker
(`livewire/translation-picker`) moves onto the resource `LinkTranslation` (it serves both forms already), so
content's `LinkTranslations` goes too.

**Kept for the Blocks list until item 7 (a second allowed duplicate, with its removal point):** `ListsEntries`,
`EntryListQuery` (stripped to the Blocks list's flat query; `ListsEntries` builds its query through it; added
2026-12-14, Task 3 review), `TrashEntry`, `RestoreEntry`, `DeleteEntry`, `EmptyEntryTrash`, `BulkEntries`, `SetEntryStatus` and the partials
`partials/admin/content/{list-table,list-tabs,list-dialogs}`, used by `BlockListPage` alone; each gets a docblock
line "Blocks list only; removed in roadmap item 7". Content types' lists never call them.

**The prune:** one prune for `entries`. `PruneEntryTrash` (the `hata:content-prune` command and the hourly prune on
opening a list) stays the owner of every entry's trash, block types included, because its subtree rule is content's;
`PruneRecordTrash` and `hata:resources-prune-trash` skip the content kind. Item 7 or 6b folds them.

The field partials (`partials/admin/content/fields/*`) are the form core's and stay (renamed later, not here).

### 8. Cost

- The list: the same queries as today's content list for 1 and 20 rows (counts in one query, the group's records
  eager-loaded with the columns the chips need, terms in one query per taxonomy, authors in one).
- The form: no more queries than today's entry form (the measure is taken before the change and asserted after).
- Registering a type costs no query; `isAvailable()` reads the in-memory active list.

### 9. Docs and decisions

- `docs/specs/content.md`: the Admin section shrinks to what is content's own and points at resources.md; the
  Content types table renames the methods; storage (`entries.shared`).
- `docs/specs/resources.md`: the third kind of resource, JSON fields, the group column seam, tree list and tree
  trash, language move, `HasAuthor`, `HasTemplate`, `isAvailable()`, `targets()`, `addressWriter()`.
- `docs/specs/admin-extensions.md`: targets per resource kind.
- `docs/specs/blocks.md`: the block type's form is the resource form.
- `docs/decisions.md`: decision 108 "Content types are resources over `entries`", superseding the parts of
  57, 58, 63–67 and 84 that it changes; CLAUDE.md index line.
- `docs/theme-guide.md` and `hata:content-type`'s stub: the renamed methods.

## Tasks (sketch for the plan)

1. **Storage and engine seams** (Opus): the migration and data move, `Entry` on the concerns, the group-column seam,
   JSON fields in the form core, `Resource::targets()`, `isAvailable()`, `treeRelation()`, `addressWriter()`.
2. **`ContentType extends Resource` and the form** (Opus): the class, renamed methods, default `form()`
   (common parts, `Terms` field, Template, Author, placement card), routes and menu, `SaveRecord` writing content,
   language move.
3. **The list and the actions** (Opus): tree order and tree trash, "All languages" rule, content columns and
   filters on the resource list, the remaining actions on the resource ones, removal of the old pages and actions.
4. **Docs, decision, generator, demo** (inline): specs, decision 108, stub, theme guide, demo types.

Then the final review (Fable: the project is architectural), the three-database suites, the owner's browser pass.

## Left to the builder

- Exact names of the new migration helpers (`authored()`, `templated()`) and of `RecordAddress`'s methods.
- Where `EntryListQuery`'s pieces land inside the resource list (a query object or the page).
- How the `Terms` field draws on a phone (as today's card).
- The order of the side column's cards (keep today's content order).

## Calls I made (for the owner to check)

1. The content type's API takes Resource's names (`modelLabel()`, `pluralModelLabel()`, `navigationIcon()`);
   `label()`, `pluralLabel()`, `icon()` are removed.
2. `form()` and `table()` are overridable by a type, with `fields()` as the short way.
3. Content types keep `content.*` extension targets and do not answer `resources.*`.
4. The tree trash rule (subtree goes with its page) becomes every tree resource's, changing today's resources.
5. Author and Template become generic resource concerns; Terms stays content's (a `Terms` field).
6. The content actions and list partials the Blocks list still uses stay until item 7, marked; one prune for entries
   (`PruneEntryTrash`), the resource prune skips content types.
8. One `Resources` registry with a kind (`Site`, `Core`, `Content`) instead of a second lookup path.
9. "All languages" by default becomes every translatable resource's list rule (changes today's resources).
10. A shared JSON column is synced whole; keys removed from code stay in it.
11. `touchTranslationGroup()` keeps `entry_groups.updated_at` moving for the sitemap.
7. Content's addresses stay on `EntryPaths` behind one seam until 6b.
