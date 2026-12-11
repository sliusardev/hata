# Resources: public pages (v0.13.0)

Date: 2026-12-11. Follows "Release 3" of `2026-12-07-resources-design.md` and builds on the translations, publishing
and trash of `2026-12-10-resource-translations-design.md`. Settled with the owner in conversation.

## Why

A site shows its own models (the demo's equipment catalogue) on the public site without making a content page for
every record: "a mechanism to show everything, so pages need not be created". The owner wants to see the waiz
catalogue on the site in every language, at catalogue addresses (`/catalog/<category>/<item>`).

Hata is a framework for developers: **everything is code**. What is public, where, at which address and with which
fields is declared in the resource class and in the theme's views, changed in the repository and deployed through
CI/CD. The admin gets no switches for any of it.

## Goals

- A resource opts in to public pages in code: `publicAddress()` returns how its records are addressed, or null
  (the default: no public pages, nothing changes).
- Three address shapes, chosen per resource:
  - **flat**: `/<base>/<slug>` (`PublicAddress::base('dealers')`);
  - **a tree in itself**: `/<base>/<parent…>/<slug>` (`->nestedIn('parent')`, a `BelongsTo` to the same model);
  - **under another resource**: `/<parent's base>/<parent's path>/<slug>` (`PublicAddress::under(Category::class,
    'category')`), sharing the parent resource's base.
- The base is per language (`base(['uk' => 'kataloh', 'en' => 'catalog'])` or one string for all).
- The full path is stored (`path`), so a lookup is one indexed query at any depth.
- A changed slug or a moved record (a new parent) keeps its old addresses as 301 redirects, for the record and every
  record under it (its descendants and the records of child resources), in a fixed number of queries.
- Pages:
  - the bare base (`/catalog`) lists the resource's top records (the roots of a tree; every record when flat);
  - a record's page shows the record, its ancestors (for breadcrumbs), its children in the tree and, when another
    resource sits under it, that resource's records filed directly under it, a page at a time;
  - drafts, scheduled records and trashed ones answer 404, except a preview for a viewer who may edit the resource;
  - the language switcher and `hreflang` lead to the record's translations, `sitemap.xml` lists every public record
    in every language.
- Theme chains, like content's: `theme::resources.<key>.show` → `hata::site.resource`, and
  `theme::resources.<key>.list` → `hata::site.resource-list`. Variables ready to print, no queries in views.
- Templates reach resource records from anywhere: `resource_records('equipment', limit: 6)` (e.g. "latest items"
  on the home page), as `records()` does for content.
- The demo's waiz theme shows its catalogue from the resources; the catalogue pages it imported go.

## Non-goals

- Admin switches for anything above (the owner: everything is code, deployed through CI/CD).
- Resource records in menus (`MenuItems`, `Link`), block positions' rules, or as the chosen home page.
- An admin field for choosing a record's template (content's `template` field): resources choose it in code (below).
- Records at the site's root without a base (the owner's option 3): every address that is not a page would cost a
  query.
- A record whose page shows records of subcategories too by default (only the records filed directly under it; a
  resource changes that with `getPublicRecordsQuery()`).

## Anti-goals

- Any extra query for an address that is not a resource's (the first segment is matched in memory).
- A query per row in a list, per breadcrumb or per child.
- Two records at the same address; a page or a type taking a resource's base.
- A trashed or draft record reachable by a guest.

## Approaches

Address shape (owner's choice: **nested addresses through the relation, stored as a path, with redirects**):

1. Flat addresses with a base, a lookup by `slug`. Simplest, cheapest, but no category in an item's address.
2. **Nested through the relation, the full path stored in a `path` column** (chosen). One indexed query at any depth;
   renaming or moving a record rewrites the paths under it and stores redirects, as `EntryPaths::move()` does for
   pages. Flat stays available: a resource that declares no nesting is shape 1.
3. Like 2 at the site's root, sharing the address space with pages, so waiz's old addresses stay exactly as they
   are. Rejected: a resource query for every address that is not a page, and pages and records competing for paths.

Where the shape is chosen (owner: **in code only**): a method on the resource, not a site setting. Changing it
rewrites every path, which is a deployment, not an editor's switch.

## Design

### Declaring

```php
// EquipmentCategoryResource
public function publicAddress(): ?PublicAddress
{
    return PublicAddress::base(['uk' => 'kataloh', 'en' => 'catalog', 'pl' => 'katalog'])
        ->nestedIn('parent');
}

// EquipmentResource
public function publicAddress(): ?PublicAddress
{
    return PublicAddress::under(EquipmentCategoryResource::class, 'category')
        ->description('summary')   // the head's description; else none
        ->image('photo_id');       // the head's image and the list's picture; else none
}
```

`Hata\Resources\PublicAddress` (a small immutable value): `base(string|array)`, `under(class-string<Resource>,
string $relation)`, `nestedIn(string $relation)`, `description(string $column)`, `image(string $mediaColumn)`.
A base is one slug segment per language, a language missing from the array has no addresses (no pages in it).

**Refused at registration** (`Resources` throws, as for every other mistake there; decision 89):
- a base that is not one segment in the slug format, or that equals a content type's base, another resource's base,
  a reserved slug (`ReservedSlugs`) or a language prefix;
- `under()` naming a resource without public addresses, or forming a cycle; `nestedIn()`/`under()` naming a
  relation that is not a `BelongsTo` (to the same model for `nestedIn`, to the parent resource's model for `under`);
- a translatable resource under a resource that is not translatable, or the other way round;
- a model without the `slug` and `path` columns' trait (`HasPublicAddress`).

Every resource base becomes a reserved slug (pages cannot take it), in each of its languages.

### Storage

- Migration macro `$table->sluggable()`: `slug` and `path` (`string`, 255, as `entries`: a longer column cannot be indexed with `locale` on MySQL), with the unique index
  `(locale, path)` when the table is translatable, else `(path)` (the database's backstop against two records at one
  address; final review I1). Called after `translatable()`.
- Model trait `Hata\Resources\Concerns\HasPublicAddress`: `url(?string $locale = null)`, `scopeAtPath()`, and keeps
  `path` in step on save (below).
- `path` is the record's path **below the base**: `extrusion-equipment/extruder-wz-70`. A record under another
  resource stores its parent's path as its prefix, so two resources that share a base share one address space.
- A non-translatable resource's record has the same path in every language; its pages answer under every active
  language that has a base (alternates: every such language).
- Redirects: a new Hata table `resource_redirects` (`resource` key, `locale` nullable, `path`, `record_key` unsigned big integer (resource keys are integers),
  timestamps; unique `(resource, locale, path)`), the counterpart of `entry_redirects`. A migration, never an edit
  of a shipped one (decision 71).

### Saving (in the admin, `SaveRecord`)

- When the resource has a public address the form gets an **Address** card in the side column, like content's:
  the slug, the full address it gives, "Open on site" for a saved record. The site declares no slug field; a
  resource form that declares a field named `slug` or `path` is refused at registration.
- An empty slug is made from the record's title (`getRecordTitle()`, transliterated as `EntryPaths::slugFrom()`),
  with `-2`, `-3`… on a clash.
- Validation: the slug format, not reserved at the root, and unique in its address space in that language: no other
  record of this resource or of a resource that shares the base holds the same `path` (`resources.form.slug.taken`).
- Inside the save transaction, with the parent row locked (as `EntryPaths::lockForSave()`): the new path is the
  parent's path + slug. When it changed, `ResourcePaths::move()` rewrites the record's path and, in one `UPDATE` per
  table, every path that starts with the old one in this resource and in every resource under it (same language),
  then upserts the old paths into `resource_redirects` and deletes redirects whose path is now held. A fixed number
  of queries, whatever the number of descendants.
- Restoring from the trash re-checks the path; on a clash the slug gets a suffix. A restored record stores no
  redirects (its old addresses answered nothing while it was in the trash).
- `hata:resources-paths {resource?}` builds `slug` (when empty) and `path` for existing records (an import, a
  seeder, a model that just got public addresses), roots first. Records saved outside the admin with plain
  Eloquent get their path from the trait's `saving` hook (one query for the parent's path when it is not loaded).

### Routing (`ContentRouter`)

- `candidates()` already matches the first segment against type bases in memory. Resource bases join that match
  (a map built once per request from the registry). A content type's base wins nothing over a resource's: they can
  never be equal (refused at registration).
- A resource base hit: a bare base is the resource's list. Otherwise one query per resource that shares the base,
  in the order parent first (`where(locale, path)`), so one query when the record belongs to the parent resource,
  two otherwise. On a miss, one query on `resource_redirects`, then the target by key.
- `ContentLookup` and `ContentMatch` carry either an `Entry` or a resource record (a small `PublicRecord` contract
  both meet: `isPublic()`, `url()`, `locale`), so `LookUpContent` (before the session) and the controller treat
  both alike. Preview: a viewer who may `<key>.edit`.

### The page (`ResourcePage`, the counterpart of `EntryPage`)

- One query for the record (above), one for its translations' paths (none on a one-language site), one for its
  ancestors (all at once, by their paths, which are the prefixes of its own), one for its children and one for the
  child resource's records a page at a time (with their count), one for the images of everything shown. No query
  in a view.
- Variables: `record`, `resource`, `fields` (the record's form fields as rows ready to print, through the same
  presenter as content's `DisplayFields`), `ancestors` (records, root first, each with `url()`), `children`
  (records), `records` (paginator, the child resource's records) with `recordsResource`, `image`.
- Head (`PageMeta`): the title from `getRecordTitle()`, the description and image from `description()`/`image()`,
  the canonical, `hreflang` and `og:locale:alternate` from the alternates.
- The list (`/catalog`): the top records (roots of a tree; all of a flat resource), public only, ordered by the
  resource's `defaultSort()` when it has one, else by its key, a page at a time. Variables `resource`, `records`.
- Built-in views `hata::site.resource` and `hata::site.resource-list`: plain, in the look of `site.entry` and
  `site.list`, styled by `site.css`.

### Hooks: every part can be changed in code

Owner (2026-12-11): "resources must be as flexible as possible: own templates, anything of our own; add the methods
it needs". Every step of the public side is a method on the resource with Hata's behaviour as its default, in the
style of the admin's `getEloquentQuery()`/`getPages()`. A hook that runs queries of its own costs what it runs; the
defaults keep the costs stated below.

| Method | Default | For |
|---|---|---|
| `publicAddress(): ?PublicAddress` | null | opting in, the shape and the base |
| `getPublicEloquentQuery(): Builder` | the model's query, `public()` when `Publishable`, without trashed | extra conditions for everything public (a flag, a stock column); the router, lists, sitemap and `resource_records()` all start from it |
| `getPublicListQuery(): Builder` | the public query, roots of a tree | what `/catalog` lists |
| `getPublicChildrenQuery(Model $record): Builder` | the record's tree children | the children on a record's page |
| `getPublicRecordsQuery(Model $record): ?Builder` | the child resource's records filed directly under it | e.g. records of subcategories too; null shows none |
| `publicPerPage(): int` | 24 | the page size of both paginated lists |
| `template(Model $record): ?string` | null | a record's own template (above) |
| `listTemplate(): ?string` | null | the list's own template, chained the same way |
| `publicViewData(Model $record): array` | `[]` | extra variables for the record's view (merged over Hata's, Hata's names cannot be replaced) |
| `publicListViewData(): array` | `[]` | extra variables for the list's view |
| `publicMeta(Model $record, PageMeta $meta): void` | nothing | changing the head (title, description, image, robots) after Hata filled it |
| `slugFor(Model $record): string` | the slug of `getRecordTitle()` | how an empty slug is made |
| `inSitemap(): bool` | true | leaving the resource out of `sitemap.xml` |
| `getPublicPages(): array` | `[]` | replacing a page whole: `['show' => MyShowController::class, 'list' => …]`, an invokable controller (or a full-page Livewire component, themes may use Livewire) that gets the resolved record, the language and the preview flag; Hata still does the lookup, the 404s, the preview gate and the redirects |

Refused at registration: a `getPublicPages()` key other than `show`/`list`, or a class that is not invokable or a
Livewire component.

### Content types get the same code hook

Owner (2026-12-11): a content page may get a specific Blade file chosen in code, as resource records do. Content
already has per-record templates chosen by an editor (`entries.template`, the theme's manifest `templates`,
`ThemeViews::template()`). New: `ContentType::template(Entry $entry): ?string` (default null) returns a template
key; when the theme in use has `templates/<key>.blade.php` it heads the chain **before** the editor's choice (code
wins), else it is skipped. Unlike the editor's choice it need not be offered in the manifest for the type (the code
is the developer's own), but it must be a key (`ThemeRepository::isKey()`). Used for records, terms and the chosen
home record alike. No query. `docs/specs/themes.md` ("Choosing the template") and `docs/specs/content.md` document it.

### Sitemap

`Sitemap` adds, for each resource with a public address: its list in each language, and every public record in
each language with `lastmod` from `updated_at` and its alternates, streamed in groups like entries. Its
`lastModified()` takes the newest `updated_at` of those tables too.

### Themes

- Chains: `theme::resources.<key>.show` → `hata::site.resource`; `theme::resources.<key>.list` →
  `hata::site.resource-list`. A theme's coverage report (`ThemeViews::coverage()`) lists them.
- Per-record templates, chosen in code (owner, 2026-12-11): `Resource::template(Model $record): ?string` (default
  null) names a template for that record; the chain becomes `theme::resources.<key>.<template>` →
  `theme::resources.<key>.show` → `hata::site.resource`. A name the theme does not have falls through to `show`.
  The method gets the loaded record, so it costs no query. Refused: a name that is not a slug, or `show`/`list`.
- `resource_records(string $key, ?int $limit = null, ?Model $under = null)`: the public records in the current
  language, with their images loaded (one query, a second for images).
- `docs/specs/themes.md` and `docs/theme-guide.md` document the chains and the variables.

### The demo

`EquipmentCategoryResource` and `EquipmentResource` declare the addresses above; a migration adds `sluggable()` to
both tables (dropping the equipment's own `slug` field); `hata:resources-paths` fills the paths; the waiz theme gets
`resources/equipment-categories/show`, `resources/equipment-categories/list` and `resources/equipment/show`, built
from its current catalogue templates; the imported catalogue pages are trashed and their menu links point at the
new addresses.

## Cost per request

- An address whose first segment is not a resource base: no change.
- A record: as above, at most two queries more than a content record (ancestors, and the second resource sharing
  the base on a miss of the first).
- Saving: one query to lock the parent, one to check the path; on a move, a fixed number per table under it.

## Docs

`docs/specs/resources.md` (a "Public pages" section, and "Known limits" updated), `docs/specs/themes.md`,
`docs/theme-guide.md`, `docs/specs/content.md` (the router asks resources too), `docs/specs/package.md` (the new
command), decision 100 in `docs/decisions.md` and its line in `CLAUDE.md`.

### Extending the public side from modules

Owner (2026-12-11, approving the design): "everything must be flexible and open to additions: we will write our own
plugins or components later, and must be able to extend and add to all of it". Besides the per-resource hooks,
the public side gets the same extension style as the admin (decision 81: one registry base, reached through
`Hata`):

- **Address sources** (`Hata::publicSources()`, a `Registry` of `PublicSource` entries). `ContentRouter` stops
  knowing entries and resources by name: it asks the registered sources in order, each claiming its bases in memory
  and answering a lookup, a redirect lookup, a list, its sitemap lines and its alternates. Hata registers
  `content` (entries) and `resources`; a module (the future shop, a plugin) adds its own source with its own bases
  and records, and gets the router, `LookUpContent`, previews, redirects, `hreflang`, the switcher and the sitemap
  without touching Hata. The base clash check runs across every source.
- **View data** (`Hata::publicViewData()`, a targeted registry like the admin's, targets `content.*`,
  `content.<type>`, `resources.*`, `resources.<key>` and a source's own): a module adds variables to any public
  page without replacing its view (e.g. a "related products" list). Hata's own variable names cannot be replaced.
- **Head** (`Hata::publicMeta()`, same targets): a module adjusts `PageMeta` (structured data, robots) after the
  page's own hook.
- **Events** for what a module only listens to: `PublicPageResolved` (the record or list, before render) and
  `ResourcePathsMoved` (old and new paths, e.g. to purge a CDN).
- `PublicAddress` is `Macroable`; every Hata class on the public side is resolved from the container, so a module
  may bind its own subclass.

### Settled after the builder check (my calls)

- **Which fields are public: none unless named.** A resource form is an admin form and may hold internal fields
  (costs, notes). `PublicAddress::fields(['model', 'summary', 'body', 'gallery', 'specs'])` lists the fields
  `fields` (and the built-in view) print; without it `fields` is empty and the built-in view shows the title, the
  image and the description. A name not in the form is refused at registration. The presenter (content's
  `DisplayFields`, generalised to take a `Form` and a model) prints the field kinds content prints, plus a
  relationship Select (the related record's title) and a relationship Repeater (rows of its listed sub-fields);
  `Link` and `MenuItems` stay skipped as in content. A theme's own view may of course read any column of `$record`:
  that is the developer's code.
- **An empty parent relation.** `nestedIn()`: a record without a parent is a root of the tree, at
  `/<base>/<slug>`, and is in the list. `under()`: a record without a parent lives at `/<base>/<slug>` too (one
  address space, so the uniqueness check covers it), but is not in the list (the list is the parent resource's
  roots). Before a parent is deleted for good (`ForceDeleteRecord`, `EmptyRecordTrash`, `PruneRecordTrash`), its
  children are moved to the base (`ResourcePaths::move()` with redirects), since the database's `nullOnDelete` runs
  no model events.
- **Public queries start from `getPublicEloquentQuery()`, not `getEloquentQuery()`.** The admin query may depend on
  the signed-in user, and the lookup runs before the session. Its default is the bare model query (with `public()`
  and without trashed). A second resource with public pages on one model is refused at registration (final review).
- **Saves outside the admin.** The path logic lives in the `HasPublicAddress` trait (model events inside the save's
  transaction), not in `SaveRecord`: a plain-Eloquent save, an import or a seeder that renames or moves a record
  moves its descendants and stores redirects like the admin does. A taken path gets a numeric suffix (the admin
  validates first, so it never sees the suffix). `hata:resources-paths` stays for records that predate the columns.
- **A model without `Publishable` or `SoftDeletes` may have public pages:** every row is public, preview never
  applies, nothing is trashed.
- **The demo keeps its slugs.** The migration drops the old global unique index on `slug`, keeps the values (the
  waiz slugs) and `sluggable()` adds only what is missing (`path` and the `(locale, path)` index; the macro is
  idempotent about an existing `slug` column through a `sluggable(existingSlug: true)` flag);
  `hata:resources-paths` fills the paths and only the empty slugs (the Polish test rows).

## Calls made by me, open to correction

- A non-translatable resource's records answer in every language with the same path.
- A record's page lists only the child resource's records filed directly under it.
- A record under a trashed or draft parent still answers (as pages do under a hidden parent).
- Preview needs `<key>.edit`, as content's preview needs the type's edit permission.
- The slug is an Address card added by Hata, not a field the site declares.

## Left to the builder

- The exact markup of the built-in views and of the Address card, in the look of the existing ones.
- Class names inside `src/` beyond those named here.
