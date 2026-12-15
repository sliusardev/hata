# Root addresses and content's public side on the resource address engine (release 6b) — design and plan

Date: 2026-12-15. Target: v0.23.0. Branch: `public-addresses`. Roadmap item 6, second half (6a: content types on the
resource engine, v0.20.0, decision 108).

## Intent

After 6a a content type is a resource in the admin, but its public side is still a second engine: `EntryPaths`
(slugs, paths, moves, redirects), `EntrySlug`, `entry_redirects`, `ContentSource` (lookup, preview, alternates,
sitemap), `EntryPage` (the page and the list), next to `ResourcePaths`, `ResourceSlug`, `resource_redirects`,
`ResourceSource` and `ResourcePage` doing the same job for resources. 6a allowed this one duplicate behind
`Resource::addressWriter()` with 6b as its removal point.

The owner also asked (2026-12-12) that **the addresses at the site's root** (`/<slug>`) be ownable by any resource or
module, not only by the pages type: a generic owner of the root, configured in code, with a lookup order and one slug
space across tables.

Success: one address engine (`ResourcePaths`) writes every public path, one source (`ResourceSource`) answers every
Hata address, one page builder (`ResourcePage`) draws every record and list; a resource may live at the root beside
the pages; a visitor, an editor and a theme see the same site as today.

## Goals

1. **Root owners.** A resource declares root addresses in code: `PublicAddress::root()`, or `''` for a language in
   `base([...])` (content's "a type at the root in this language"). Every root owner, in any table and any source,
   shares one address space: a path at the root is held once.
2. **Content addresses on `ResourcePaths`.** `Entry` uses `HasPublicAddress`; `ContentType::publicAddress()` is
   built from the type's `base()` and `hierarchical()` (`nestedIn('parent')`), null for a block type. `EntryPaths`,
   `EntrySlug`, `RecordAddress`'s second implementation and `entry_redirects` go.
3. **Content's public side on `ResourceSource` and `ResourcePage`.** `ContentSource` and `EntryPage` go; what is
   content's own (the body and galleries, terms and term pages, a type's list, blocks, the home page, its theme views)
   becomes the `ContentType`'s overrides of the resource's public hooks.
4. **One sitemap path, one prune.** Content's sitemap lines come from `ResourceSource`; content types' trash is
   pruned by `PruneRecordTrash` (through `ResourcePaths::purging()`), block types stay on `PruneEntryTrash` until
   item 7.
5. **No extra cost.** A content page, a list, a redirect and a miss cost what they cost today on a site whose root
   holds only the pages; each further root table adds one query to a root miss, never to a hit of an earlier owner.

## Non-goals

- Blocks' own pages (item 7); `entry_groups` stays (block placements, the home page, menu links point at it).
- The home page stays a record of the pages type (decision 79). Choosing any root resource's record as the home is
  later work; the lookup moves onto the engine, the setting does not change.
- Content types in panels other than the admin; tenancy.
- A switch in the admin for any of it: addresses stay code (decision 100).

## Anti-goals

- A changed address, a lost redirect, a lost `hreflang`, a changed sitemap, or a theme that has to rename its views.
- A content save that writes a path twice (model event + `SaveRecord`) or costs more queries than today.
- Two root owners that can both hold `/about` in one language.

## Constraints

- Shipped migrations never edited (decision 71): `entry_redirects` rows move into `resource_redirects` in a new
  migration with a working `down()`.
- No compatibility shims before real sites ([no compatibility before real sites]): the demo is updated in the same
  release.
- Filament's names where the meaning is the same. Flux free only. `en` and `uk` translations in the same change.
- Specs and decisions in the same commits: content, resources, admin-extensions ("Public pages"), themes, blocks
  (the home/list block contexts), package, theme guide; decisions 59, 79, 100 and 108 marked where changed; a new
  decision 111.

## Design

### 1. Root owners

- `PublicAddress::root()` = a base of `''` in every language; `base(['uk' => '', 'en' => 'blog'])` = at the root in
  Ukrainian, at `/blog` in English (content's types can do this today). `nestedIn()` works at the root (pages);
  `under()` a root owner files records below the owner's paths, as today below a base.
- **One space.** `Resources::sharingBase()` treats `''` as one base: every root owner in the language shares it,
  whatever its table. `ResourcePaths::holder()` and `uniqueSlug()` already ask one query per resource sharing the
  base; they are grouped **per table** (`Resource::addressScope()` narrows a shared table: content types add
  `whereIn('type', …)`), so all root content types cost one query together.
- **Reservation.** A root record's first segment must not be a reserved name (`ReservedSlugs`) nor any base of any
  source in that language (today `EntryPaths::isReserved()`, for pages only). It moves into
  `ResourcePaths::isReserved()` for every root owner.
- **Other sources at the root.** `PublicSources::claim()` today returns the first source claiming `''`. It returns
  **every** root claimer in order, and `ContentRouter` asks them in turn until one answers. A module source that
  claims the root answers a new `PublicSource::holds(string $locale, string $path): bool` (default:
  `lookup($locale, '', $path) !== null`), which `ResourcePaths` asks when it checks a root path, so a page cannot
  take a path a module serves and the module's own writes ask `Hata::publicSources()->rootHolder()` the same way.
  Hata ships no such module; the API and its test source are the contract.
- **Lookup order.** Resources at the root, in the `Resources` registry's order (Hata registers the content types
  before the site's resources), then other sources by their `order`. With one space the order matters only for
  data written around Hata; it also sets the cost: a hit of the first owner costs one query.
- **The redirects** of every root owner are one query on `resource_redirects` (`resource` in the root owners of the
  language), as the `under()` pairs do today.

### 2. Content's addresses on `ResourcePaths`

- `Entry` gets `HasPublicAddress`, so every Eloquent save of an entry (the admin, a seeder, an import, the demo's
  seeders) keeps its path, as resources do. The hooks find the resource of a record through
  `Resources::publicResourceOf($model)`, which gains a table seam: for a shared model it asks
  `Resource::ownsRecord($model)` (a content type: `$model->type === key()`), from an in-memory map, no query. A
  block type's entry has no public resource and the hooks do nothing.
- `ContentType::publicAddress()` (not final, owner 2026-12-15: a type may return its own `PublicAddress` like any
  resource; by default it is built from `base()` and `hierarchical()`):
  `PublicAddress::base(<base per language, '' at the root>)`, `->nestedIn('parent')` when hierarchical. A type with
  no base in any language is `root()`. Fields, description and image come from the type's `without()`/`supports()`.
- What `EntryPaths` had and `ResourcePaths` lacks becomes generic:
  - **the index seam**: `pathIndex()` for `entries` is `(type, locale, path)`; `ResourcePaths` reads it from
    `Resource::pathIndex()` (default `(locale, path)` / `(path)`), so the unique-index refusal maps to `slug` as now;
  - **moving to another language** (`EntryPaths::relocate()`): `ResourcePaths::saving()` already rebuilds the path
    when the language changes and refuses a record with children; it gains `relocate`'s redirect (the old language
    and path kept as a 301), which 6a's generic language move then uses for every resource;
  - **the group lock** (`lockEntries(..., $group)`): `ResourcePaths::lockForSave($withGroup)` already takes it; the
    content checks ("changed meanwhile", "parent invalid") are the same `SaveLock` checks;
  - **the parent's language**: a page's parent must be a live record of the same language (content's rule) is
    `ResourcePaths`' existing rule for `nestedIn()`.
- Gone: `EntryPaths`, `EntrySlug`, `RecordAddress` (one writer left: `Resource::addressWriter()` and the interface
  fold into `ResourcePaths`, which `SaveRecord` and the Address card call directly), `EntryRedirect`,
  `entry_redirects`.
- **Migration**: `entry_redirects` rows → `resource_redirects` (`resource` = type key, `record_key` = `entry_id`),
  then the table is dropped; `down()` recreates it and moves the content rows back.
- `hata:resources-paths` builds content types' paths too; `hata:content-…` commands that only rebuilt paths go.

### 3. Content's public side on `ResourceSource` and `ResourcePage`

- **One source.** `ResourceSource` (key `resources`) answers every Hata address; `ContentSource` goes. The public
  hook targets stay what they are: content types answer `content.*` and `content.<type>` (decision 108 call 3,
  `Resource::targets()`), so `Hata::publicViewData('content.posts')` keeps working. A theme sees no change.
- **The lookup** stays one indexed query for a record (entries: `where(locale, path)->whereIn(type, …)`), one more
  for a redirect or a miss; a bare base is the type's list with no query; a taxonomy has no list at its base
  (`Resource::hasPublicList()`, true by default, false for a taxonomy).
- **Preview** is `Resource::allows('edit')` for every kind (content's `EntryPolicy::preview()` is `<type>.edit`
  already); `maySomePreview()` covers content types and resources in one loop.
- **The page.** `ResourcePage::show()` and `list()` drive both kinds; a content type overrides the public hooks it
  needs, with today's `EntryPage` logic moved into them: `publicViewData()` (body, galleries, terms, the term page's
  records filed under it), `publicMeta()` (description, share image, `og:type`), the view candidates
  (`ThemeViews::entry()`, `term()`, `list()`: the theme's `content/<type>/show|term|list` names do not change),
  `getPublicRecordsQuery()` for a type's list. `BlockContext::forRecord()`/`forList()` is called by `ResourcePage`
  for any resource with a theme that has positions (a resource page may then show blocks; today only content pages
  do: stated in the spec).
- **The home page.** `HomePage` reads its record through the pages type's query; `ResourceSource::respond()` keeps
  the 301 from the chosen page's own address to the language's home. `HomeController` draws the record through
  `ResourcePage::show(..., home: true)`.
- **The sitemap.** `ResourceSource::sitemap()` yields every resource's lines, content types included: records a
  group's translations together, a type's list when it has a public record in the language, taxonomies' terms that
  have a public record filed under them; `newestPerType()` moves with it for `Sitemap::homes()`.

### 4. The prune

Content types' trash moves to `PruneRecordTrash`/`EmptyRecordTrash` (their subtree rule is the generic tree trash
since 6a; `ResourcePaths::purging()` detaches a child whose parent is deleted for good: `entries.parent_id` is
`nullOnDelete`). `PruneEntryTrash`, `hata:content-prune` and the prune on opening a list keep only the block types,
marked "removed in roadmap item 7".

### 5. Cost (asserted)

| Request | Today | After |
|---|---|---|
| a page at the root (`/about`) | 1 + translations + image | same |
| a record below a type's base (`/blog/x`) | 1 + … | same |
| an old path (redirect) | 2 + record | same |
| a miss at the root, pages only | 2 | 2 |
| a miss at the root, pages + one root resource | — | 3 (one record query per root table and one shared redirect query; per extra table: +1) |
| an address under no base and no root owner | 0 | 0 |
| a type's list | 2 (+1 images) | same |
| saving a page without an address change | no address query | same |

The tests in `tests/Feature/Content/Public*` and `tests/Feature/Resources/Public*` that count queries keep their
numbers; new ones cover the root miss with two owners.

### 6. Docs and decisions

- `docs/specs/content.md`: "Slugs, paths and redirects" and "Public side" shrink to what is content's own and point at
  resources.md; `docs/specs/resources.md`: root owners, `holds()`, `ownsRecord()`, `pathIndex()`,
  `hasPublicList()`, the language move's redirect, blocks on resource pages; `admin-extensions.md` ("Public
  pages": one source); `themes.md` (unchanged names, blocks on resource pages); `package.md` (the migration).
- `docs/decisions.md`: 111 "Every public address is written and answered by the resource engine; any resource may
  own the root", marking 59, 100 (the router's sources), 108 (the address seam) where changed; the CLAUDE.md index.
- `website/` guides for resources at the root ([keep specs updated]).

## Calls I made (for the owner to check)

1. **One public source for everything Hata ships** (`resources`); `ContentSource` goes. Content types keep their
   `content.*` hook targets and theme view names, so sites and themes see no change.
2. **The root is one address space across tables and sources** (stricter than today, where two root content types
   could each hold `/about` and the earlier registered won). The demo and the suite have only one root type.
3. **Lookup order at the root:** the `Resources` registry's order (content types first), then module sources by
   `order`; no separate "root priority" setting, since one space makes order matter only for data written around
   Hata.
4. **A module at the root answers `holds()`** so pages can't take its paths; its own writes check the others
   through `PublicSources::rootHolder()`.
5. **`entry_redirects` is merged into `resource_redirects`** (migration with `down()`); `EntryRedirect` goes.
6. **`RecordAddress` and `addressWriter()` go** (one writer left); `SaveRecord` and the Address card call
   `ResourcePaths`.
7. **The language move stores a redirect for every resource** (content's behaviour becomes the rule).
8. **Blocks may show on resource pages** (a theme's positions apply to any public page, not only content's).
9. **The home page stays a pages-type record**; only its lookup moves.
10. **Content types' trash is pruned by the resource prune**; the entry prune keeps block types until item 7.

## Plan (4 tasks)

Tests per task: the task's own and nearest files, phpstan on touched paths, SQLite only; the three databases at the
end ([focused tests per change], [parallel DB suites]).

### Task 1 — Root owners in the engine (Opus subagent, Sonnet reviewer)

- `PublicAddress::root()`, `''` in a base array; `Resources` registration checks (a root owner `under()` nothing;
  `nestedIn()` allowed), `sharingBase('')` across tables, `publicBases()` without `''`.
- `Resource::addressScope()`, `ownsRecord()`, `pathIndex()`, `hasPublicList()`; `Resources::publicResourceOf()`
  with the shared-table map.
- `ResourcePaths`: holder/uniqueSlug grouped per table, `isReserved()` for every root owner (reserved names, every
  source's bases), module `holds()`; the language move's redirect.
- `PublicSources::claim()` → every root claimer in order, `rootHolder()`; `ContentRouter` asks them in turn;
  `PublicSource::holds()`.
- `ResourceSource`: root lookup across root owners, one redirect query, `hasPublicList()`.
- Tests: a workbench resource at the root beside the pages (lookup, one space both ways, reserved names, redirects,
  the cost rows of section 5), a test module source at the root.

### Task 2 — Content's addresses on `ResourcePaths` (Opus subagent, Sonnet reviewer)

- `Entry` + `HasPublicAddress`; `ContentType::publicAddress()`, `addressScope()`, `ownsRecord()`, `pathIndex()`.
- `SaveRecord`, `ResourceFormPage` (Address card, prefix, parent keys) and `RestoreRecord`/`ForceDeleteRecord` call
  `ResourcePaths`; `RecordAddress`, `addressWriter()`, `EntryPaths`, `EntrySlug` removed; content's slug messages
  mapped to the resource ones where they say the same (`taken_trashed` kept).
- Migration `entry_redirects` → `resource_redirects`, `EntryRedirect` removed; `hata:resources-paths` over content.
- Content types onto `PruneRecordTrash`/`EmptyRecordTrash`; `PruneEntryTrash` narrowed to block types.
- Tests: the content path, slug, move, redirect, language-move, restore and trash tests moved onto the engine with
  the same expectations; seeders writing entries get paths.

### Task 3 — Content's public side on `ResourceSource`/`ResourcePage` (Opus subagent, Sonnet reviewer)

- `ContentType` public hooks (view data, meta, views, list query, `hasPublicList()`); `ResourcePage` blocks context
  and `home: true`; `HomePage`, `HomeController`, `ResourceSource::respond()` home redirect.
- Sitemap: content lines and `newestPerType()` in `ResourceSource`; `Sitemap::homes()` reads it.
- `ContentSource`, `EntryPage` removed; `LookUpContent`, `SetContentLocale`, `ContentController` on the one source.
- The home: `HomePage` resolves through a chain (the site's own `/` route always wins; then the chosen pages
  record, the theme's home view, Hata's introduction), so v0.24.0 adds `Hata::home()` and a record of any public
  resource without changing it (owner 2026-12-15). A test of a site with `content.types = []` (admin, public site,
  home, sitemap) and of a site route for `/`.
- Tests: every public content test (pages, posts, terms, lists, previews, languages off, alternates, home, sitemap,
  robots, theme views, `publicViewData`/`publicMeta` on `content.*`) green unchanged except class names; query
  counts held.

### Task 4 — Docs, decision, website, demo (inline, me)

- Specs, decision 111, CLAUDE.md index, release notes for v0.23.0, website guides.
- Demo: one resource at the root (the browser check), `vendor:publish` assets if a view changed, re-run
  `hata:resources-paths`.

Then the final review (Fable: architectural), the three-database suites, the owner's browser pass, merge, tag
v0.23.0.
