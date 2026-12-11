# Resources: public pages — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A resource declares public addresses in code (flat, a tree, or under another resource), and its records
get public pages, lists, redirects, hreflang and sitemap lines through a source registry that modules can extend.

**Architecture:** `ContentRouter` stops knowing entries by name and asks registered `PublicSource`s
(`Hata::publicSources()`): `content` wraps today's entry logic unchanged, `resources` answers for every resource
with a `publicAddress()`. Paths are stored per record (`path`, below the base) and kept in step by the model trait
`HasPublicAddress` through `ResourcePaths` (moves rewrite descendants in one `UPDATE` per table and store
`resource_redirects`). Pages render through theme chains with code-chosen templates, hooks on the resource, and
targeted registries for modules.

**Tech Stack:** PHP 8.4, Laravel 13, Pest 5 on Testbench, Blade (public side, never Livewire unless a site's
`getPublicPages()` chooses it).

**Spec:** `docs/superpowers/specs/2026-12-11-resource-public-pages-design.md` (read it whole first; the "Hooks",
"Extending the public side from modules" and "Settled after the builder check" sections are binding).

## Global Constraints

- Owner (2026-12-11): **performance, DRY, KISS and design patterns** in every task. Reuse what content already
  has instead of a second copy (path moves' `prefixSwap()`, `DisplayFields`' presenter, `EntryPage::withPage()`,
  the registry bases, the translation chips); share by extracting, never by copying. Choose the simplest design that
  works, but where a flexible one (a hook, a registry, a container binding, a strategy object) costs about the same,
  build the flexible one. A reviewer rejects duplicated logic and any query that a view or a loop repeats.
- Branch `resource-public-pages` from `main`; never push or tag without the owner.
- No extra query for an address whose first segment is not a resource base (matched in memory).
- No query in any view; lists eager-load images in one query.
- `slug` and `path` are `string` (255), as `entries.path`; index `(locale, path)` when translatable, else `(path)`.
- Slug format is content's: `ContentRouter::PATH_PATTERN` per segment (`[a-z0-9]+(?:-[a-z0-9]+)*`); slugs from titles via `Str::slug()` (transliterates Cyrillic), as `EntryPaths::slugFrom()`.
- Resource keys are integers (already enforced by `Resources::register()`), so `resource_redirects.record_key` is `unsignedBigInteger`.
- Shipped migrations are never edited: `resource_redirects` is a new migration in `database/migrations` (decision 71).
- Every new `hata::` translation key goes into `resources/lang/en` and `resources/lang/uk` in the same change.
- Public pages stay plain Blade styled by `resources/css/site.css`; if CSS changes, `npm run build` and commit `dist/`.
- Hata never names `App\…`; fixtures live in `tests/fixtures/Resources` with tables in a new `workbench/database/migrations` file.
- Each task runs its own tests (`vendor/bin/pest tests/Feature/<dir>`), plus `vendor/bin/pint` and `composer types:check` on changed files; the full `composer test` only before release.
- Every change to routes, permissions, forms, actions or rules updates its spec in the same commit (Task 8 finishes the docs, but each task edits the spec lines it changes).

## Review Focus

1. **A category and an item with the same path in one base** (item `pumps/a` vs subcategory `pumps/a`): saving the second must fail validation (`resources.form.slug.taken`), and a plain-Eloquent save must suffix (`a-2`). Pinned in Task 3.
2. **A language missing from `base([...])`**: no pages, no alternates, no sitemap lines in it, and the switcher leaves it out; the address under another language's base answers 404. Pinned in Task 4.
3. **A guest on a draft/trashed record or its old path**: 404 before the session (no redirect leaks a hidden target), while an editor with `<key>.edit` gets the preview. Pinned in Task 4.
4. **Renaming a root category with 2 levels below and items in each**: every descendant and item moves, each old path 301s to its new one, and the query count is the same for 3 and for 30 descendants. Pinned in Task 3.
5. **Existing content routing unchanged after the source refactor** (types at root, taxonomy lists, entry redirects, a type's bare base): the whole `tests/Feature/Content` and `tests/Feature/Themes` suites stay green with no edits to their assertions. Pinned in Task 1.

---

### Task 1: Public sources registry; content becomes the first source

No behaviour change: today's entry routing, lists, previews, redirects and sitemap move behind `PublicSource`.

**Files:**
- Create: `src/Support/Public/PublicSource.php` (abstract, implements `Hata\Support\Admin\Registry\Entry`), `src/Support/Public/PublicSources.php` (extends `Registry`), `src/Support/Public/PublicLookup.php`, `src/Support/Public/PublicMatch.php`, `src/Support/Public/PublicRecord.php` (interface), `src/Support/Content/ContentSource.php`
- Modify: `src/Support/Content/ContentRouter.php`, `ContentLookup.php`/`ContentMatch.php` (become `PublicLookup`/`PublicMatch`; delete the old classes and update every reference), `src/Http/Controllers/ContentController.php`, `src/Http/Middleware/LookUpContent.php`, `src/Support/Seo/Sitemap.php`, `src/Models/Entry.php` (implements `PublicRecord`), `src/Hata.php` (`publicSources()`), `src/HataServiceProvider.php` (register `content` in the `booting` callback with the other Hata entries)
- Test: `tests/Feature/Public/PublicSourcesTest.php`

**Interfaces:**
- Produces:
  - `interface PublicRecord { public function isPublic(): bool; public function url(?string $locale = null): string; public function publicLocale(): ?string; }`
  - `abstract class PublicSource implements Entry` — `key`, `order`, `permission` (always null); `abstract public function bases(string $locale): array` (list of first segments this source claims in the language; `''` means "the root", only content uses it); `abstract public function lookup(string $locale, string $base, string $rest): ?PublicLookup` (`$rest` is the path below the base, `''` for the bare base; before the session, no viewer); `abstract public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch`; `abstract public function respond(PublicMatch $match, Request $request): Response|RedirectResponse`; `abstract public function sitemap(array $activeLocales): Generator` (yields `<url>` chunks); `public function lastModified(): ?CarbonImmutable { return null; }`
  - `final readonly class PublicLookup { __construct(public PublicSource $source, public ?PublicRecord $record, public bool $redirect, public mixed $list = null) ; isPublic(): bool }` (`list` is source-specific: a `ContentType` for content, a `Resource` for resources)
  - `final readonly class PublicMatch` with named constructors `record(PublicSource, PublicRecord, bool $preview)`, `redirect(string $url)`, `list(PublicSource, mixed $list)`
  - `PublicSources::claim(string $locale, string $firstSegment): array{PublicSource, string}|null` (in memory: the source whose base equals the segment, else the source claiming the root with the full path); `PublicSources::assertBaseFree(string $base, string $owner): void` throws `LogicException` naming both owners when a base (in any language) is already claimed or reserved (`ReservedSlugs::contains()`).
  - `Hata::publicSources(): PublicSources`

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Public/PublicSourcesTest.php`:
  - `it registers content as the first public source` — `Hata::publicSources()->has('content')` and `->find('content') instanceof ContentSource`.
  - `it lets a module source claim a base and answer its address` — a test-local anonymous `PublicSource` claiming `widgets` returns a record for `widgets/blue`; `$this->get('/widgets/blue')` gives 200 with the body the source's `respond()` returned; `/widgets/missing` 404.
  - `it refuses a source base equal to a content type base` — adding a source claiming `pages`' base throws `LogicException` mentioning both keys.
  - `it runs no query for an address the module source does not claim` — `DB::enableQueryLog()`, GET an address of no type and no source: the query log holds no `select` beyond the content type's own (compare with the count before the module source was added: equal).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Public/PublicSourcesTest.php` — expected FAIL (classes missing).
- [ ] **Step 3: Implement** the classes above. `ContentSource` holds today's code moved verbatim from `ContentRouter::lookup()/resolve()/candidates()/first()`, `ContentController::listOf()/alternates()` and `Sitemap::homes()/records()/lists()/terms()`; `ContentRouter` keeps `PATH_PATTERN` and `LOOKUP_ATTRIBUTE` and becomes the dispatcher (`lookup(string $locale, string $path): ?PublicLookup` via `claim()`, `resolve(...)` delegating to the lookup's source). `ContentController::__invoke` keeps its 404/language-off/home-redirect rules and ends in `$match->source->respond($match, $request)`. `Sitemap::lines()` yields the homes, then each source's `sitemap()`; `lastModified()` takes the max of its own query and every source's `lastModified()`. `ContentTypes::register()`'s base check also calls `assertBaseFree()` for non-content sources.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Public tests/Feature/Content tests/Feature/Themes tests/Feature/Seo tests/Feature/Blocks` — expected PASS, with no assertion edited in the existing suites (Review Focus 5).
- [ ] **Step 5: Commit** — `git commit -m "Public sources: the router asks registered sources; content is the first"`

### Task 2: Declaring public addresses; storage; registration refusals

**Files:**
- Create: `src/Resources/PublicAddress.php` (`final`, `Macroable`, immutable), `src/Resources/Concerns/HasPublicAddress.php`, `database/migrations/2026_12_11_000001_create_resource_redirects_table.php`, `src/Models/ResourceRedirect.php`, `workbench/database/migrations/2026_12_11_000001_create_fixture_public_tables.php`, fixtures `tests/fixtures/Resources/{CatalogSection,CatalogItem,Dealer}.php` and `{CatalogSectionResource,CatalogItemResource,DealerResource}.php`
- Modify: `src/Resources/Resource.php` (hook methods, all with defaults), `src/Resources/Resources.php` (refusals), `src/Resources/ResourceRegistrationException.php`, `src/Providers/ResourcesServiceProvider.php` (`sluggable()` macro)
- Test: `tests/Feature/Resources/PublicAddressRegistrationTest.php`

**Interfaces:**
- Produces:
  - `PublicAddress::base(string|array $base): self` (array `locale => slug`), `::under(string $resourceClass, string $relation): self`, `->nestedIn(string $relation): self`, `->fields(array $names): self`, `->description(string $column): self`, `->image(string $mediaColumn): self`; readers `baseFor(string $locale): ?string`, `bases(): array<string,string>|string|null`, `parentResource(): ?string`, `parentRelation(): ?string`, `treeRelation(): ?string`, `publicFields(): list<string>`, `descriptionColumn(): ?string`, `imageColumn(): ?string`. An `under()` address has no base of its own: `Resources` resolves it to the parent's.
  - `Resource` methods (defaults per the spec's Hooks table): `publicAddress(): ?PublicAddress` (null), `getPublicEloquentQuery(): Builder`, `getPublicListQuery(): Builder`, `getPublicChildrenQuery(Model $record): Builder`, `getPublicRecordsQuery(Model $record): ?Builder`, `publicPerPage(): int` (24), `template(Model $record): ?string`, `listTemplate(): ?string`, `publicViewData(Model $record): array`, `publicListViewData(): array`, `publicMeta(Model $record, PageMeta $meta): void`, `slugFor(Model $record): string`, `inSitemap(): bool` (true), `getPublicPages(): array` ([]); `final hasPublicPages(): bool`.
  - `Resources::publicResources(): list<Resource>` (with addresses, parents before children), `Resources::sharingBase(Resource $r): list<Resource>` (the root resource of the chain first, then each `under()` child in registration order), `Resources::baseOwner(Resource $r): Resource`.
  - `Blueprint::sluggable(bool $existingSlug = false)`: adds `slug` (unless `$existingSlug`) and `path` as nullable `string`, index `(locale, path)` when the table has `locale`, else `(path)`. (Nullable: a record without a path yet has no page.)
  - `resource_redirects`: `id`, `resource` string 64, `locale` string 12 nullable, `path` string, `record_key` unsignedBigInteger, timestamps; unique `(resource, locale, path)`; index `record_key`.
  - Fixtures: `fixture_catalog_sections` (name, parent_id self FK nullOnDelete, position, translatable, publishable, softDeletes, sluggable, timestamps) with `CatalogSectionResource::publicAddress()` = `base(['en' => 'catalog', 'uk' => 'kataloh'])->nestedIn('parent')`; `fixture_catalog_items` (name, section_id FK nullOnDelete, summary, secret_cost, photo_id, translatable, publishable, softDeletes, sluggable, timestamps) with `under(CatalogSectionResource::class, 'section')->fields(['summary'])->description('summary')->image('photo_id')`; `fixture_dealers` (name, city, sluggable, timestamps; not translatable, not publishable) with `base('dealers')`. None registered by default; tests register them.

- [ ] **Step 1: Write the failing tests** in `PublicAddressRegistrationTest.php` (one `it` each, each expecting `ResourceRegistrationException` whose message names the resource and the reason):
  base not a slug (`'Catalog'`, `'a/b'`); base equal to the `pages` type's base; base equal to another resource's; base reserved (`'admin'`, a language code `'uk'`); `under()` a resource without an address; `under()` cycle (A under B under A); `nestedIn('maker')` where `maker` is a `BelongsTo` to another model; `nestedIn('specs')` (a `HasMany`); translatable under non-translatable; model without `HasPublicAddress`; form declaring a field `slug` or `path`; `fields(['nope'])`; `getPublicPages()` with key `edit` or a non-invokable class; plus `it accepts the three fixture resources and orders the base-sharing chain` — `sharingBase(CatalogItemResource)` returns `[CatalogSectionResource, CatalogItemResource]`, and `baseOwner()` of the item is the section resource.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Resources/PublicAddressRegistrationTest.php` — FAIL.
- [ ] **Step 3: Implement** `PublicAddress`, the `Resource` hooks with their defaults, the macro, the migration and model, the fixtures, and the refusals in `Resources::register()`. Bases of every language are checked with `Hata::publicSources()->assertBaseFree()` and become reserved for content paths (`EntryPaths::isReserved()` consults `Resources::publicResources()` bases at the root).
- [ ] **Step 4: Run** the new test and `vendor/bin/pest tests/Feature/Resources` — PASS.
- [ ] **Step 5: Commit** — `"Resources: declare public addresses; sluggable(), resource_redirects, refusals"`

### Task 3: Paths: computing, moving, redirects, deletes and restores

**Files:**
- Create: `src/Support/Resources/ResourcePaths.php`, `src/Events/ResourcePathsMoved.php`
- Modify: `src/Resources/Concerns/HasPublicAddress.php` (model events), `src/Actions/Resources/{ForceDeleteRecord,EmptyRecordTrash,PruneRecordTrash,RestoreRecord}.php`
- Test: `tests/Feature/Resources/PublicPathsTest.php`

**Interfaces:**
- Consumes: Task 2's `PublicAddress`, `Resources::sharingBase()`, fixtures.
- Produces:
  - `ResourcePaths::pathFor(Resource $resource, Model $record): string` (parent's path + `/` + slug, or slug alone at the base; parent read through the relation, one query when not loaded)
  - `ResourcePaths::isTaken(Resource $resource, string $path, ?string $locale, ?Model $ignore): bool` (across every table in `sharingBase()`, trashed rows included)
  - `ResourcePaths::uniqueSlug(Resource $resource, Model $record, string $slug): string` (`-2`, `-3`… while taken)
  - `ResourcePaths::move(Resource $resource, Model $record, string $newPath, bool $keepOldPaths = true): void` — the record's path, then one `UPDATE … SET path = <prefixSwap> WHERE locale = ? AND path LIKE 'old/%'` per table in the base chain at or below this resource (reuse `EntryPaths::prefixSwap()`'s driver logic: extract it to a shared static helper), upsert old paths into `resource_redirects` keyed by each row's own resource, delete redirects whose path is now held; dispatches `ResourcePathsMoved(string $resourceKey, ?string $locale, string $oldPath, string $newPath)`.
  - `ResourcePaths::detachChildren(Resource $resource, Model $parent): void` — before a delete for good: each direct child (tree and `under()` resources) moved to `slug` at the base with redirects.
  - `HasPublicAddress` hooks (resolve the record's `Resource` via `Resources::forModel(static::class)`; add that finder to `Resources` if missing): `saving` — empty slug → `slugFor()`; `slug` normalised via `Str::slug()`; on clash, `uniqueSlug()`; `saved` — when the computed path differs, `move()` inside the save's transaction (wrap in `DB::transaction` when none is open).

- [ ] **Step 1: Write the failing tests** in `PublicPathsTest.php`:
  - `it stores the path of a root, a child section and an item` — `catalog` tree: root `pumps`, child `pumps/deep`, item in child → `pumps/deep/blue-pump`.
  - `it makes a slug from the title, transliterating` — section `name = 'Насоси'`, empty slug → `nasosi`.
  - `it suffixes a slug taken by a record of the other resource in the same base` — section `pumps/a` exists; item in `pumps` with slug `a` saved by Eloquent → `pumps/a-2` (Review Focus 1, plain-save half).
  - `it moves every descendant and item on a rename and keeps redirects` — rename root `pumps` → `water-pumps`: child and both items have the new prefix; `resource_redirects` holds 4 rows (`pumps`, `pumps/deep`, two items) pointing at the right `record_key` and `resource` (Review Focus 4).
  - `it moves in a fixed number of queries` — count queries for a rename with 3 descendants, then with 30: equal.
  - `it removes a redirect whose path a record takes again` — rename back: no redirect row with the restored path.
  - `it keeps languages apart` — an `uk` record with path `pumps` is untouched by the `en` rename.
  - `it detaches children before a delete for good` — `ForceDeleteRecord` on a section: its item moves to `blue-pump` at the base with a redirect from the old path.
  - `it suffixes a restored record whose path was taken meanwhile and stores no redirect for it`.
  - `it dispatches ResourcePathsMoved with the old and new paths` (`Event::fake([ResourcePathsMoved::class])`).
  - `it gives a flat non-translatable record its slug as the path with a null locale scope` (Dealer).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Resources/PublicPathsTest.php` — FAIL.
- [ ] **Step 3: Implement** `ResourcePaths`, the trait hooks and the action changes.
- [ ] **Step 4: Run** the test file and `vendor/bin/pest tests/Feature/Resources` — PASS. Run `PublicPathsTest` on MySQL and PostgreSQL too (`DB_CONNECTION=mysql DB_DATABASE=hata_testing DB_USERNAME=root vendor/bin/pest …`, then `pgsql`), because of `prefixSwap()`.
- [ ] **Step 5: Commit** — `"Resources: paths kept in step, moves with redirects, detach before delete"`

### Task 4: The resources source: lookup, preview, redirects, alternates

**Files:**
- Create: `src/Support/Resources/ResourceSource.php` (extends `PublicSource`, key `resources`, order after `content`)
- Modify: `HasPublicAddress` (implements `PublicRecord`: `url()` via `ContentLocales::route('content', ['path' => base.'/'.path], $locale)`, `isPublic()` = `Publishable` → `isPublic()`, else not trashed), `src/Providers/ResourcesServiceProvider.php` (register the source)
- Test: `tests/Feature/Resources/PublicRoutingTest.php`

**Interfaces:**
- Consumes: Task 1's `PublicSource`/`PublicLookup`/`PublicMatch`, Task 2/3.
- Produces: `ResourceSource::bases($locale)` from `Resources::publicResources()` (base owners only); `lookup()` — `''` → `PublicLookup` list of the base owner; else one query per resource in `sharingBase()` order on the bare model query `where(locale, path)` (drafts and scheduled included, trashed left out by `SoftDeletes`' own scope) — the record whatever its status, as content does; on a miss one query on `resource_redirects` (`whereIn resource`, `locale`, `path`) then the target by key; `resolve()` — preview when not public and `Gate::forUser($viewer)->allows(<key>.edit)`, else null; redirects only to a record the viewer may see; translations (one query: `groupRecords` limited to `id, locale, translation_group, path` and public unless the viewer may preview; none on a one-language site); a language for which the resource has no base → null. Note: `getPublicEloquentQuery()` decides *public*-ness for lists, sitemap and `resource_records()`; the single-record lookup uses it too for guests (a record outside it is not public), so `isPublic()` for a resource record = "is in `getPublicEloquentQuery()`" — check it by applying the query's wheres to the found key only when the resource overrides the hook (`(new ReflectionMethod($r, 'getPublicEloquentQuery'))->class !== Resource::class`), so the default path costs no extra query.

- [ ] **Step 1: Write the failing tests** in `PublicRoutingTest.php` (sections and items registered, languages en+uk active):
  - `it finds a section and an item at their addresses in each language` — `/catalog/pumps` and `/ua/kataloh/nasosi` (the uk prefix per `ContentLocales::prefix()`) give 200.
  - `it answers 404 for a language missing from the base array` — a third active language `pl` with no base: `/pl/catalog/pumps` 404 and no alternate for `pl` in the head (Review Focus 2).
  - `it hides a draft, a scheduled and a trashed record from a guest before the session` — 404, and the query log shows the session never started (no `sessions` query when the driver is database; else assert `LookUpContent` aborted: the response has no `Set-Cookie`) (Review Focus 3).
  - `it previews a draft for a viewer with edit and refuses one with view only`.
  - `it redirects an old path with 301 and no-cache, and 404s a redirect to a hidden record for a guest`.
  - `it lists hreflang alternates of the public translations`.
  - `it serves a non-translatable flat record in every language` — `/dealers/acme` and `/ua/dealers/acme` 200 (base string applies to all).
  - `it runs one query for an item when the base owner misses and the item hits, and none extra for /about` (`pages` record at `about`).
  - `it lets a site's own route win inside a resource base` — a test route `Route::localized(fn () => Route::get('catalog/special', fn () => 'site route'))` answers `/catalog/special` and `/ua/kataloh`… stays the resource's (the content route is a `fallback()`; the owner relies on sites having fully their own routes).
  - `it runs the resource's own public query only when the hook is overridden` — a subclass narrowing on `name != 'hidden'` 404s that record for a guest.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** `vendor/bin/pest tests/Feature/Resources/PublicRoutingTest.php tests/Feature/Public tests/Feature/Content` — PASS.
- [ ] **Step 5: Commit** — `"Resources: the resources public source"`

### Task 5: The page and the list: views, variables, head, hooks, templates

**Files:**
- Create: `src/Support/Resources/ResourcePage.php`, `resources/views/site/resource.blade.php`, `resources/views/site/resource-list.blade.php`, `src/Support/Public/PublicViewData.php` and `PublicMetaHooks.php` (targeted registries), `src/Events/PublicPageResolved.php`
- Modify: `src/Support/Content/DisplayFields.php` (generalise: `of(Entry $entry)` stays; new `forForm(Form $form, Model $record, array $names): array` sharing `present()`; adds relationship Select → related title, relationship Repeater → rows of sub-fields), `src/Themes/ThemeViews.php` (`resource(Resource, Model): string`, `resourceList(Resource): string`, `coverage()` adds `resource`), `ResourceSource::respond()`, `src/Hata.php` (`publicViewData()`, `publicMeta()`), `src/Support/Content/ContentSource.php` (apply the same two registries and the event for entries/lists, targets `content.*`/`content.<type>`), `resources/lang/{en,uk}/site.php` (any new labels)
- Test: `tests/Feature/Resources/PublicPageTest.php`, `tests/Feature/Public/PublicExtensionsTest.php`

**Interfaces:**
- Consumes: Tasks 1–4.
- Produces:
  - View variables (record page): `record`, `resource`, `fields` (from `PublicAddress::fields()`; `[]` without it), `ancestors` (`Collection`, root first, one query by `whereIn path` of the prefixes), `children` (`getPublicChildrenQuery()` → `get()`), `records` (`?LengthAwarePaginator` from `getPublicRecordsQuery()` with `publicPerPage()`), `recordsResource` (`?Resource`), `image` (`?Media`), `preview` (bool) — then `publicViewData()` merged, then the registry's data merged; a key colliding with Hata's names throws `LogicException` in local/testing, is dropped with a warning elsewhere (the `ReportsMistakes` convention).
  - List variables: `resource`, `records` (paginator of `getPublicListQuery()`), plus `publicListViewData()` and the registry.
  - Chains: record → `theme::resources.<key>.<template()>` (when a key per `ThemeRepository::isKey()` and not `show`/`list`) → `theme::resources.<key>.show` → `hata::site.resource`; list → `theme::resources.<key>.<listTemplate()>` → `theme::resources.<key>.list` → `hata::site.resource-list`.
  - Head: `PageMeta` title `getRecordTitle().' - '.config('app.name')`, og title, description from `descriptionColumn()` (plain text, trimmed to 160 via the existing helper content uses), image from `imageColumn()`, canonical (with `?page=` via `EntryPage::withPage()`), then `publicMeta()`, then the `publicMeta` registry. Preview → noindex.
  - `getPublicPages()['show'|'list']`: invoked through the container with named arguments `record`, `resource`, `locale`, `preview` (list: `resource`, `locale`); a Livewire full-page class is rendered with those as mount parameters.
  - `PublicPageResolved(string $sourceKey, ?PublicRecord $record, mixed $list)` dispatched before render.
  - `Hata::publicViewData()->on('resources.equipment')->add(key, Closure(array $context): array)` and `Hata::publicMeta()->on(...)->add(key, Closure(PageMeta $meta, array $context): void)` — entries keyed and ordered like other targeted registries.

- [ ] **Step 1: Write the failing tests.** `PublicPageTest.php`:
  - `it prints only the named fields` — item page shows `summary`, never `secret_cost` (fixture value `SECRET-123` absent from the body).
  - `it gives breadcrumbs root first and lists children and the items under a section` — section page: child sections in `children`, items in `records`, paginated at `publicPerPage()` (override to 2 in a subclass; `?page=2` shows the third).
  - `it lists the roots of the tree at the bare base` and `it lists every dealer at /dealers`.
  - `it renders the theme's per-record template chosen by template()` — fixture theme `tests/fixtures/themes/…` gains `resources/catalog-items/showcase.blade.php`; `template()` returns `showcase` for one record → that view; an unknown name falls to `show`, then to `hata::site.resource`.
  - `it merges publicViewData and refuses a Hata variable name`.
  - `it lets publicMeta change the head` and `it fills title, description, image, canonical`.
  - `it hands the page to a getPublicPages controller` — controller returns `"custom {$record->name}"`.
  - `it renders a record page in a fixed number of queries` (record, translations, ancestors, children, records + count, images): assert the count for an item with 2 ancestors equals the count with 4.
  `PublicExtensionsTest.php`:
  - `a module adds a variable to every resource page and to one content type's pages`; `a module changes the head of one resource`; `PublicPageResolved is dispatched for entries and resource records`.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement**; built-in views in the look of `site/entry.blade.php` and `site/list.blade.php` (same layout `hata::layouts.site`, breadcrumbs, a grid of children/records with images, the pagination partial). **Step 4: Run** `vendor/bin/pest tests/Feature/Resources tests/Feature/Public tests/Feature/Themes tests/Feature/Content` — PASS.
- [ ] **Step 5: Commit** — `"Resources: public pages and lists, templates in code, hooks and module registries"`

### Task 6: The admin: Address card, validation, open on site

**Files:**
- Create: `resources/views/partials/admin/resources/address-card.blade.php`
- Modify: `src/Livewire/Admin/ResourceFormPage.php` (state `address.slug`, the card in the side column after Publication), `src/Actions/Resources/SaveRecord.php` (validate and store the slug; the move itself stays in the trait), `src/Resources/NewTranslation.php`/"Copy from" (never copy `slug`/`path`), `resources/lang/{en,uk}/resources.php` (`form.address.*`, `form.slug.taken`, `form.slug.format`, `form.slug.reserved`)
- Test: `tests/Feature/Resources/AddressCardTest.php`

**Interfaces:**
- Consumes: `ResourcePaths::pathFor()/isTaken()`, `PublicRecord::url()`.
- Produces: `SaveRecord::handle(...)` accepts `$address = ['slug' => string]` (null when the resource has no public address), errors keyed `address.slug`.

- [ ] **Step 1: Write the failing tests:** the card shows for a resource with an address and not for one without (`data-test="resource-address"`); it shows the full address and "Open on site" (`target=_blank`) for a saved record; an empty slug saves as the title's slug; `'Bad Slug'` → `address.slug` format error; a slug giving a path held by a section when saving an item → `resources.form.slug.taken` (Review Focus 1, admin half); a root section slug `admin` → reserved error; "Copy from" leaves the slug empty; renaming the slug in the form makes the old address 301.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement**, in the look of content's address field (`partials/admin/content/*`; reuse its markup classes). **Step 4: Run** `vendor/bin/pest tests/Feature/Resources` — PASS.
- [ ] **Step 5: Commit** — `"Resources: the Address card"`

### Task 7: Sitemap lines, `resource_records()`, `hata:resources-paths`, `ContentType::template()`

**Files:**
- Create: `src/Console/Commands/ResourcesPathsCommand.php`, `src/Support/Resources/PublicResourceRecords.php`
- Modify: `ResourceSource` (`sitemap()`, `lastModified()`), `src/Themes/helpers.php` (`resource_records()`), `src/Content/ContentType.php` (`template(Entry $entry): ?string`, default null), `src/Themes/ThemeViews.php` (`template()` puts the code's key first, before the editor's, needing only `isKey()` and the file to exist), `src/HataServiceProvider.php` (command)
- Test: `tests/Feature/Resources/PublicSitemapTest.php`, `tests/Feature/Resources/ResourcesPathsCommandTest.php`, `tests/Feature/Themes/CodeTemplateTest.php`

**Interfaces:**
- Produces: `resource_records(string $key, ?int $limit = null, ?Model $under = null): Collection` (current language, `getPublicEloquentQuery()`, images loaded; `$under` → `getPublicRecordsQuery($under)`); `php artisan hata:resources-paths {resource?}` (roots first, fills empty slugs and every path, prints counts, no redirects).

- [ ] **Step 1: Write the failing tests:** sitemap holds each base list per language with a base, every public record per language with `lastmod` and `xhtml:link` alternates, no drafts, none for a resource with `inSitemap()` false; `Last-Modified` moves when an item is saved; `resource_records('catalog-items', 2)` returns two public items of the current language with images loaded (query count 2); the command fills paths of rows inserted by raw `DB::table()->insert()` and is idempotent; `ContentType::template()` returning `contacts` renders `theme::templates.contacts` even when the editor chose another template, and a missing file falls back to the editor's choice / the type chain.
- [ ] **Step 2: Run** — FAIL. **Step 3: Implement.** **Step 4: Run** `vendor/bin/pest tests/Feature/Resources tests/Feature/Seo tests/Feature/Themes` — PASS.
- [ ] **Step 5: Commit** — `"Resources: sitemap, resource_records(), hata:resources-paths; content types choose templates in code"`

### Task 8: Docs and decision 100

**Files:**
- Modify: `docs/specs/resources.md` ("Public pages": declaring, shapes, hooks table, fields, paths and redirects, routing, page variables, templates, module registries, cost; "Known limits"), `docs/specs/themes.md` (chains, variables, `resource_records()`, `ContentType::template()` in "Choosing the template"), `docs/theme-guide.md`, `docs/specs/content.md` (router asks sources), `docs/specs/admin-extensions.md` (`publicSources()`, `publicViewData()`, `publicMeta()`, events), `docs/specs/package.md` (`hata:resources-paths`, `sluggable()`), `docs/decisions.md` (decision 100: "Resources have public pages declared in code, at stored nested paths, through public sources a module can extend"), `CLAUDE.md` (decision line; Resources and Themes bullets mention the new classes)
- [ ] **Step 1:** Write the docs. **Step 2:** `vendor/bin/pest tests/Feature/Localization` (translation parity) and `cd website && node scripts/sync.mjs` succeeds. **Step 3: Commit** — `"Docs: public pages of resources (decision 100)"`

### Task 9: The demo (in `/Users/vitalii/Herd/hata-demo`, its own commits)

- [ ] **Step 1:** Back up `database/database.sqlite` to the scratchpad. Migration: drop the old unique index on `slug` of `equipment_categories` and `equipment`, then `sluggable(existingSlug: true)` on both.
- [ ] **Step 2:** `EquipmentCategoryResource::publicAddress()` = `base(['uk' => 'kataloh', 'en' => 'catalog', 'pl' => 'katalog'])->nestedIn('parent')`; `EquipmentResource` = `under(EquipmentCategoryResource::class, 'category')->fields(['model', 'summary', 'body', 'gallery', 'specs'])->description('summary')->image('photo_id')`; remove the equipment form's own `slug` field. Run `php artisan hata:resources-paths`.
- [ ] **Step 3:** waiz theme: `resources/equipment-categories/{show,list}.blade.php` and `resources/equipment/show.blade.php` from `templates/catalog-category` and `catalog-item` (markup only, no comments, per the theme code style); home's "latest items" via `resource_records('equipment', 6)`; menu links to the new addresses; trash the imported catalogue pages.
- [ ] **Step 4:** In the browser (https://hata.test): `/kataloh`, a category, a subcategory, an item, the uk/en switcher, an old slug after a rename (301), `/sitemap.xml`. Commit in the demo.

## Execution notes

- Task order is strict: 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 (each consumes the previous task's interfaces).
- Before release: full `composer test` on SQLite, then the suite on MySQL and PostgreSQL; then the owner's browser pass, merge, push, tag `v0.13.0` (minor: new API; the `ContentLookup`/`ContentMatch` rename is breaking for no real site yet).
