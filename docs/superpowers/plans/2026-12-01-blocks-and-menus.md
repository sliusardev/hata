# Blocks and menus (v0.7.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Editors build and translate blocks (Text, Contacts, Slider, Menu, and any type a site adds) and place them in
positions a theme declares, with per-page rules; menus are built in the admin.

**Architecture:** Block types are non-routable content types (`BlockType extends ContentType`), so their records,
translations, trash, permissions and media usages reuse the content machinery. A `block_placements` row per block group
holds position, order and rules. A scoped `Hata\Blocks\Blocks` resolver loads the placed blocks of the current language
in one query and evaluates the rules against a `BlockContext` the public controllers set; themes print positions with
`@hataBlocks`. Two new field kinds (Repeater, MenuItems) carry slides and menu trees.

**Tech Stack:** PHP 8.4, Laravel 13, Livewire 4.4 SFC + Flux 2.21 free (admin), Blade (public), Pest 5 on Testbench,
PHPStan level 7.

**Spec:** `docs/superpowers/specs/2026-12-01-blocks-and-menus-design.md` (binding; read it whole incl. the author's calls).

## Global Constraints

- Records per language (variant A); slides and menu items belong to each translation; a Repeater or MenuItems field is never `shared()` (a registration mistake if it is).
- No query per block or per menu item on a public page: at most one query for all placed blocks of a request and one for all menu links; a page that prints no position pays nothing (assert with the query log).
- Public pages plain Blade (decision 59); no Livewire/Flux/admin JS in block views.
- Theme independence (decision 85): block data never lives in a theme; a position the active theme lacks is kept and shown as "not in this theme"; a deleted theme leaves placements inert.
- Block types share the content-type registry (one key space, permissions `<key>.view|create|edit|delete`, the Content types switch applies); they appear under Blocks in the admin menu, never in the Content group, and are left out of the content dashboard widget, the router, the sitemap, public lists and search.
- Rules: on a record page match its group/type; `only`/`except` targets may carry `children: true`; `home` is a target; `types` covers records, the type's list and its taxonomies' term pages; error pages show only `all`; a preview matches as its record.
- Missing translation: not shown unless the placement's `fallback` is on (then the default language's record).
- Menu links: entry (by group, follows the visitor's language; no public translation → item left out), home, a type's list (both via `ContentLocales::route()`), URL; up to three levels.
- Every new admin string in `en` and `uk`; Flux free only; ASCII file names; a shipped migration is never edited; dist/ rebuilt and committed when views gain Tailwind classes (check `git status dist` before any tag).
- The suite passes on SQLite, MySQL and PostgreSQL; new raw SQL works on all three (decision 82).
- Specs updated in the same commit as each change (`docs/specs/blocks.md` created in Task 1).

## Review Focus

1. A block with no translation in the visitor's language and `fallback` off → nothing printed, no empty wrapper (Task 7 test).
2. A menu item pointing at a page whose translation is a draft → left out for guests, shown for an editor's preview? Left out for everyone on public pages (Task 7 test).
3. A block type switched off in Site settings, or a draft block → never printed, the Positions page still lists it greyed (Tasks 7, 9).
4. Labels, titles and URLs in menu items and slides are escaped; a `javascript:` URL is refused on save (Task 4 test).
5. The active theme replaced by one without the block's position → the block is kept, the form shows the stored position as "not in this theme", the public page prints nothing for it (Tasks 6, 8).

---

### Task 1: Block types in the content registry

**Files:**
- Create: `src/Support/Content/BlockType.php`, `docs/specs/blocks.md`
- Modify: `src/Support/Content/ContentType.php` (`routable(): bool` default true), `src/Support/Content/ContentRouter.php`, `src/Support/Seo/Sitemap.php`, the public list/search paths, `src/Livewire/Admin/Widgets/*` (content widget), the Content menu registration in `src/HataServiceProvider.php`, `src/Console/Commands/MakeContentType.php` (`--block`)
- Test: `tests/Feature/Blocks/BlockTypeTest.php`

**Interfaces:**
- Produces: `abstract class BlockType extends ContentType` — `final routable(): false`, `final hierarchical(): false`, `final base(string $locale): null`, `without()` includes `seo`, `image` unless the type opts in, `publication` kept (status); `ContentType::routable(): bool`; `ContentTypes::blocks(): list<BlockType>` (active block types) and `ContentTypes::routable(): list<ContentType>`.

- [ ] **Step 1: Failing tests:** a fixture block type registers with permissions; it never matches a public address (`/<its slug>` 404), is absent from the sitemap, the content dashboard widget and the Content menu group; `make:content-type Notices --block` writes a class extending `BlockType` and registers it.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Blocks/BlockTypeTest.php` — FAIL.
- [ ] **Step 3: Implement**; start `docs/specs/blocks.md`.
- [ ] **Step 4: Run** the file, `tests/Feature/Content`, `tests/Feature/Seo`, `tests/Feature/Admin` — PASS.
- [ ] **Step 5: Commit** `git commit -m "Add block types: content types that are never routed"`

### Task 2: Placements

**Files:**
- Create: `database/migrations/2026_12_01_000001_create_block_placements_table.php`, `src/Models/BlockPlacement.php`, `src/Actions/Blocks/SaveBlockPlacement.php`
- Modify: `src/Models/EntryGroup.php` (`placement(): HasOne`), the morph map if needed, purge on delete-for-good (`DeleteEntry::purge()` removes the group's placement)
- Test: `tests/Feature/Blocks/BlockPlacementTest.php`

**Interfaces:**
- Produces: table `block_placements` (`id`, `entry_group_id` unique FK cascade, `position` nullable string(64), `order` int default 0, `visibility` string(8) default `all`, `targets` json nullable, `fallback` bool default false, timestamps); `BlockPlacement` casts `targets` array, `fallback` bool; `const VISIBILITIES = ['all','only','except','types']`; `SaveBlockPlacement::handle(AdminUser $actor, EntryGroup $group, array $data): BlockPlacement` (authorizes `<type>.edit`, validates: position matches the key rule or null, visibility in VISIBILITIES, targets shape — only/except: `list<array{group: int, children?: bool}|'home'>`, types: `list<string>` of active routable type keys).

- [ ] Steps: failing tests (save/update; invalid shapes rejected; a purge removes the placement; unlinking a translation keeps the placement with the group that keeps the record's original group id) → run FAIL → implement → run PASS on `tests/Feature/Blocks` → commit `"Store where a block is placed"`.

### Task 3: Repeater field

**Files:**
- Create: `src/Support/Content/Fields/Repeater.php`, `resources/views/partials/admin/content/fields/repeater.blade.php`
- Modify: `src/Support/Content/ContentTypes.php` (a shared Repeater is a registration mistake)
- Test: `tests/Feature/Blocks/RepeaterFieldTest.php`

**Interfaces:**
- Produces: `Repeater::make('slides')->fields([Field, …])->max(20)`; stored as `list<array<string, mixed>>` (each row's sub-values via each sub-field's `toStorage`); `rules()` → `'<model>.*.<sub>'` rules of each sub-field; `mediaIds()` collects sub-field media; `withoutMedia()` clears it in every row; `copyFor()` copies rows as data (already: fields are copied). Admin view: rows as cards with add, remove, move up/down (Livewire actions on the form), each sub-field drawn with the existing field partials (`model` = `<model>.<i>.<sub>`).

- [ ] Steps: failing tests (store/read rows; validation per row; media usages of images in rows; deleting a file empties it in the rows; shared repeater throws) → FAIL → implement → PASS → commit `"Add a repeater field"`.

### Task 4: Menu items field

**Files:**
- Create: `src/Support/Content/Fields/MenuItems.php`, `src/Support/Content/Fields/Link.php`, `src/Support/Blocks/MenuLink.php`, `resources/views/partials/admin/content/fields/menu-items.blade.php`
- Test: `tests/Feature/Blocks/MenuItemsFieldTest.php`

**Interfaces:**
- Produces: stored `list<array{id: string, label: ?string, link: array{kind: 'entry'|'home'|'list'|'url', group?: int, type?: string, url?: string}, children: list<…>}>` (depth ≤ 3; `id` a short random string for UI keys); `rules()` validate kinds, `url` must be `http(s)://`, `mailto:`, `tel:` or a site-relative `/…` (no `javascript:`); admin view: nested list with add item / add child / remove / move, a link-kind select, an entry picker (search by title in the record's language), a type select (routable active types). `MenuLink` value object used by the resolver (Task 7). `Link::make('link')` — one link of the same kinds and rules (`array{kind, group?, type?, url?}` or null), drawn with the same link editor; used by the Slider's rows.

- [ ] Steps: failing tests (store a 3-level tree; a 4th level rejected; `javascript:alert(1)` rejected; labels kept per translation; copyFor copies the tree) → FAIL → implement → PASS → commit `"Add a menu items field"`.

### Task 5: Hata's block types

**Files:**
- Create: `src/Support/Content/Types/Blocks/{TextBlock,ContactsBlock,SliderBlock,MenuBlock}.php`, `resources/lang/{en,uk}/blocks.php`
- Modify: `config/hata.php` (`content.types` lists the four after the content types), `config/internal/permissions.php` if types need groups there, `resources/lang/{en,uk}/{content,permissions}.php`
- Test: `tests/Feature/Blocks/HataBlockTypesTest.php`

**Interfaces:**
- Produces: keys `text`, `contacts`, `slider`, `menu` (assert no clash with the kit's routable keys); fields: Text = the body (the type keeps body support); Contacts = `phones` (Textarea, one number per line, `shared()`), `email` (Text, shared), `address` (Textarea), `hours` (Textarea), `map_url` (Text, shared); Slider = `slides` (Repeater of `image` MediaFile, `title` Text, `text` Textarea, `link` Link — Task 4); Menu = `items` (MenuItems).

- [ ] Steps: failing tests (each type registers, its form saves, translation copies lists) → FAIL → implement → PASS → commit `"Ship text, contacts, slider and menu blocks"`.

### Task 6: Theme positions

**Files:**
- Modify: `src/Themes/ThemeRepository.php`, `src/Themes/ThemeManifest.php` (`$positions: array<string, string>` key => label), `tests/fixtures/themes/full/theme.php`
- Test: `tests/Feature/Themes/ThemePositionsTest.php`

- [ ] Steps: failing tests (positions read; bad key or empty label → broken with reason; a theme without positions has `[]`) → FAIL → implement → PASS → commit `"Let a theme declare block positions"`.

### Task 7: Drawing blocks on public pages

**Files:**
- Create: `src/Blocks/Blocks.php` (scoped), `src/Blocks/BlockContext.php` (scoped), `src/Blocks/MenuResolver.php`, `resources/views/blocks/{text,contacts,slider,menu}.blade.php`
- Modify: `src/HataServiceProvider.php` (`@hataBlocks` directive, scoped bindings), `src/Themes/helpers.php` (`blocks()`, `blocks_in()`), `src/Support/Content/EntryPage.php`, `src/Http/Controllers/{ContentController,HomeController}.php`, `src/Themes/ThemeErrorPages.php` (set the context), `tests/fixtures/themes/full/layouts/main.blade.php` (prints two positions)
- Test: `tests/Feature/Blocks/DrawBlocksTest.php`

**Interfaces:**
- Produces: `BlockContext` — `forRecord(Entry $entry)`, `forHome(?Entry $record)`, `forList(ContentType $type)`, `forTerm(Entry $term)`, `forError()`, getters; `Blocks::in(string $position): list<Entry>` (published records of active block types placed there, in the context's language, fallback applied, rules matched, ordered by `order` then id; ONE query per request for all positions of the active theme, memoised); `Blocks::render(string $position): HtmlString` (each block through `theme::blocks.<type>` → `hata::blocks.<type>` with `block`, `fields`, `position`; inside the theme render guard of decision 85); `MenuResolver::resolve(list<MenuItems tree> …)` resolving every entry link of the page's menu blocks in ONE query (current language public paths), home/list via `ContentLocales::route()`; `@hataBlocks('footer')` and `blocks('footer')` print `render()`; `blocks_in('header')` returns `in()`.

- [ ] Steps: failing tests — Review Focus 1, 2, 3, 5; every rule (all/only/except with children/types incl. list and term pages/home/error/preview); fallback; ordering; query count: a page with two positions and a menu block runs ≤ 2 queries more than without blocks, a page with no position runs 0 more → FAIL → implement → PASS (`tests/Feature/Blocks`, `tests/Feature/Content`, `tests/Feature/Themes`) → commit `"Draw placed blocks in a theme's positions"`.

### Task 8: Blocks in the admin

**Files:**
- Modify: `src/HataServiceProvider.php` (menu group item `blocks` in Content, its children the active block types via the lazy provider, parent `blocks`), the entry form (`resources/views/partials/admin/content/entry-form.blade.php`, `src/Livewire/Admin/EntryFormPage.php`): a Placement card for block types (position select from the active theme's positions + the stored one marked "not in this theme"; order; visibility radio; targets pickers: records search with a "with pages under it" toggle, `home`, routable types; fallback toggle), saved with the record in its transaction via `SaveBlockPlacement`
- Test: `tests/Feature/Admin/Blocks/BlockFormTest.php`

- [ ] Steps: failing tests (menu shows Blocks with the four types as its submenu; the Placement card saves; a stored position missing from the theme is kept and labelled; another type's form has no Placement card; permissions) → FAIL → implement (UI checked with the user in the browser before finalising, memory "UI first") → PASS → commit `"Edit a block's placement in its form"`.

### Task 9: The Positions page

**Files:**
- Create: `resources/views/livewire/admin/blocks/positions.blade.php`, route `admin.blocks.positions` (permission: any block type's `view`)
- Test: `tests/Feature/Admin/Blocks/PositionsPageTest.php`

- [ ] Steps: failing tests (lists the active theme's positions with their blocks in order and each block's languages; reorders within a position (saves `order`); a section "Not in this theme" lists blocks whose position the theme lacks; drafts and switched-off types greyed; no theme → explains that the built-in look has no positions) → FAIL → implement → PASS → commit `"Add the block positions page"`.

### Task 10: Starter theme, docs, release

**Files:**
- Modify: `stubs/theme/theme.php.stub` (positions `header`, `footer`), `stubs/theme/layouts/main.blade.php.stub` and `partials/{header,footer}` (print `@hataBlocks`), `tests/Feature/Console/MakeThemeTest.php`; `docs/specs/blocks.md` (complete), `docs/specs/{themes,content,admin-menu,package}.md` ("Making a block type", "What changed for v0.7.0": new table, new config types to add to an existing site's `config/hata.php`, `permissions:sync`), `CLAUDE.md` (decision 86, Package structure line, Specs entry)
- [ ] Steps: update the stubs and the test → `composer test`, then MySQL and PostgreSQL → commit `"Document blocks and menus"` → final review → merge, push, tag v0.7.0 after `git status dist` is clean and CI is green.

### Task 11: One Blocks page with a filter by type (amendment, 2026-12-01)

The user's change after seeing the build (design, "Admin"): one sidebar item and one page with the tabs "All blocks" and
"Positions", in place of a submenu item and a list page per block type.

**Files:**
- Create: `resources/views/livewire/admin/blocks/index.blade.php`, `src/Livewire/Admin/BlockListPage.php`, a shared tab bar partial for the two tabs
- Modify: `routes/admin.php` (`admin.blocks` → the list; `content/{type}` of a block type redirects to it with `?type=`), `src/Providers/ContentServiceProvider.php` (one `blocks` item, no children), the Positions page (the tab bar), the block form's back/after-save links, `src/Livewire/Admin/EntryListPage.php` and its query only as far as sharing code needs
- Test: `tests/Feature/Admin/Blocks/BlockListPageTest.php`, the existing `BlocksMenuTest`, `BlockListTest`, `PositionsPageTest`

**Interfaces:**
- Produces: route `admin.blocks` (`<admin>/blocks`, any block type's `view`); the list of the records of every ACTIVE block type the user may view, filters `type`, `position`, language, search, the tabs of the content list incl. Trash; row and bulk actions authorised per record by its own type; "Create" offers the types the user may create; extension target of the list `content.@blocks` only.

- [ ] Steps: failing tests (menu: one item, no submenu, current on both tabs and on block forms; the list shows blocks of several types with the Type and Position columns and hides types the user may not view; each filter; `?type=` kept in the address; a row action on a type the user may not edit is refused; a bulk action over mixed types acts only where allowed; Create offers only creatable types; `content/text` redirects to `blocks?type=text`; a pages list is unchanged; the query bound does not grow with the number of blocks or types) → FAIL → implement → PASS (`tests/Feature/Admin`, `tests/Feature/Blocks`, `tests/Feature/Content`) on the three databases → specs (`blocks.md`, `admin-menu.md`, `content.md`, `package.md`, CLAUDE.md decision 87) → commit `"List every block on one page, with a filter by type"`.

