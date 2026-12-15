# HomeType and content-type form layout — design and plan (v0.24.0)

Branch `home-type`. Decision 112. Owner approved the direction 2026-12-15 (memory: roadmap-after-6b).

## Intent

The site's home is today "a pages record chosen in Site settings" (`hata.content.home_page`). It is a page in the
pages list with special cases bolted on: a badge, a card, a trash lock, a 301 from its own address, a sitemap
exclusion, a purge hook. The owner's sites are built in code through git (code-first): the home is the one screen
every site designs, and it wants its own fields (hero, features, calls to action), its own queries and its own
template, written in a class, not picked from a list.

So the home becomes its own content type, `HomeType`: one record per content language, edited from one menu item,
drawn at `/` (`/en/`, …) through the theme's `home.blade.php`. A site subclasses it through config.

The home form is the largest form of a content type on a site, so content types get the layout resources already
have (sections, tabs, side column, columns, visibility). Before that, the form core gets one container seam, so a
later `Grid`, `Fieldset`, `Split` or nested `Section` is a new class and a view, not a rebuild. The owner dropped the
full Filament layout release (2026-12-15) as overkill: the seam is what keeps that door open.

## Goals

1. **Container seam in the form core.** One contract for a schema component that holds other components; one
   recursive walk used by `Form` (fields, sections, validation, `visibleJs`, side column, rendering), `Tab`,
   `SettingsPage` and anything later (`Builder`). `Section`, `Tab`, `Tabs` implement it. **Check:** a test-only
   container class (a plain grid) with its own view works in a resource form with no change to the walk.
2. **Content types get resources' layout.** `ContentType::fields()` may return `Section`s and `Tabs`; fields of a
   content type may use `aside()`, `columnSpan()`, `hidden()`/`visible()`, `visibleJs()`/`hiddenJs()`,
   `afterStateUpdatedJs()`, and `Section::columns()`.
3. **`HomeType`** (`Hata\Content\Types\HomeType`, key `home`): a content type over `entries`, one record per content
   language linked as a group of translations, with title, body, excerpt, SEO, image, publication and blocks; its own
   fields in code (`fields()`, JSON columns, no migration).
4. **Admin:** the menu item "Home page" opens the form, no list. Languages through the language card, as any
   translatable resource.
5. **Public:** `/` chain: site's own `/` route → the home record, public in the current language → the theme's
   `home.blade.php` with no record → Hata's plain home / introduction.
6. **Code extends it:** `'home' => App\Hata\HomeType::class` in config; `publicViewData()`, `publicMeta()`,
   `template($record)`; registries `content.home` (form cards, …) for modules.
7. **Removed:** the `home_page` setting and everything that hangs on it.

## Non-goals

- `Grid`, `Group`, `Fieldset`, `Split`, nested sections, placeable built-in cards (Publication, SEO…) — later, on
  the seam, only when a real site asks.
- Generic singletons (`ContentType::single()`): About, Contacts stay pages (owner).
- A section builder on the home (owner): the home is code. The `Builder` field is a separate later release.
- A home record of any other resource. The chain keeps `steps()` so it can be added later.
- Compatibility: no shim for `hata.content.home_page` (no real site yet).

## Anti-goals

- `/` costs more queries than today (today: one `entries` query + the image's, only with a home chosen).
- A site with no content (`content.types = []`, `home => null`) queries `entries` at `/` (asserted today by
  `SiteWithoutContentTest`, keep).
- A content type without layout in `fields()` looks different from today.
- A site's form code that worked breaks (the seam is internal).

## Constraints

- Filament 5 is the reference for names and behaviour (`Section`, `Tabs`, `columnSpan`, `aside`).
- Decision 97: `Field::problemIn(FormPlace)` is the one place that says what applies where.
- Theme files: markup only, logic in `src/` (memory theme-code-style).
- Translations in `en` and `uk` in the same change.
- Every changed section updates its spec and the website guide in the same commit.

## Design

### A. Container seam (form core)

- New interface `Hata\Forms\Components\Contracts\Container` (name is the builder's call, Filament calls these
  "layout components"): `children(): list<Field|Container>` and `isAside(): bool`, plus whatever the renderer needs
  (`view(): string`). `Section`, `Tab`, `Tabs` implement it.
- One walker (`Hata\Forms\Schema` or static methods on `Form`; builder's call): `fields(list)`, `containers(list)`,
  `each(list, fn)` — recursive. Every `instanceof Section || instanceof Tabs` branch in `Form.php` (≈10 places, lines
  114, 135, 257, 278, 369, 392, 460, 1179, 1210), `Tab.php:93/97` and `SettingsPage.php:246` goes through it.
- `ContentTypes::register()` (≈ line 78, "holds fields only, not sections or tabs") is rewritten to walk
  containers and apply `problemIn()` to every field inside.
- Safety net first: before changing anything, Task 1 adds render tests that pin today's HTML of a resource form
  with a section (with `columns()`), tabs and an aside section (`data-test` hooks and wire:model paths), so the
  refactor proves it draws the same.
- Renaming in containers must keep three things consistent: the Livewire state path (`data.fields.x`,
  `data.shared.x`), validation keys, and `visibleJs`/`$get()` paths (a type writes `$get('phone')`; Task 1 decides
  whether that is rewritten to `fields.phone` or `$get` resolves type-relative names, and tests it).
- Rendering: the form's view draws a container through its own view with its children, recursively. Today's views
  of a section card and tabs become those views; the HTML stays the same (snapshot-like tests keep passing).
- Rules that are rules, not structure, stay as checks: a `Section` holds no `Section`; `Tabs` sit at the top level;
  `aside()` inside a section is ignored. They throw where they throw today.
- **Check (test):** `tests/Fixtures/...TestGrid` implements `Container` with a view of its own (a CSS grid of its
  children); a resource form `[TestGrid::make()->schema([TextInput a, TextInput b])]` renders, validates, saves both
  fields, honours a child's `visibleJs()`. No change outside the fixture.

### B. Content types get resources' layout

- `ContentType::fields()` returns `list<Field|Section|Tabs>`. `valueFields()`, `sharedFields()`, `localFields()`,
  `field()` and the search index read fields through the walker.
- Naming: a type names its fields `title`, `phone`… as today; `mappedFields()` renames them to `fields.<name>` /
  `shared.<name>` inside containers too (rebuilding the container with renamed children, or renaming in place before
  the form is built; builder's call).
- Placement in the default `form()`:
  - **no container in `fields()`** → exactly today: own fields in the "Fields" card in the main column, `shared()`
    ones in the side "For all languages" card;
  - **any container in `fields()`** → the type controls placement: its top-level items go into the main column in
    order (a section or field with `aside()` into the side column), after body/excerpt and before SEO; no automatic
    "Fields"/"For all languages" cards. A top-level plain field among containers is drawn as itself (no card).
    (My call: a type that builds a frame owns it, the same rule the owner set for the dropped layout release.)
- `problemIn(FormPlace::ContentType)` stops refusing: `aside()`, `columnSpan()`, `hidden()`/`visible()`,
  `visibleJs()`/`hiddenJs()`, `afterStateUpdatedJs()`. Still refused: relationship fields, `translatable()`,
  `unique()`, `disabled()`, `disableOptionWhen()`, `getSearchResultsUsing()`, `password()`, `confirmed()`, a
  `required()` closure.
- State hooks (`afterStateHydrated`, `afterStateUpdated`, `beforeStateDehydrated`), `formatStateUsing()`,
  `dehydrated()`/`dehydrateStateUsing()`: lift them too **if** the content form runs them through `SaveRecord` as a
  resource's form does (since 6a it is a resource form). The builder verifies with a test per hook; any hook that
  does not run stays refused, with the reason in the report.
- A theme's settings (`FormPlace::ThemeSettings`) and a repeater's row keep their refusals.
- Block types are content types: they get the same, for free.

### C. `HomeType`

- `Hata\Content\Types\HomeType extends ContentType`, `KEY = 'home'`, not hierarchical, `base()` null, no public
  address of its own (`publicAddress()` null: `/` is the home chain's, not `ResourcePaths`'); a home record's
  `url()`/`publicUrl()` is the home address of its language (`HomeType::recordUrl()`, final review). It is not in
  `ResourceSource`, the sitemap's record lines, `Link::linkableResources()` or the theme's record chain.
- Config: `'content' => ['home' => \Hata\Content\Types\HomeType::class, ...]` in `config/hata.php`; a class
  extending `HomeType`, or `null` to switch the home type off. Registered by `ContentServiceProvider` after
  `content.types` (not listed there; a site type with key `home` is refused at registration). Not switchable in Site
  settings' content types list (it is on when configured). `hata:install` writes nothing new (the default is in the
  package config); the stub/generator gets `hata:home` (`php artisan hata:home` writes `app/Hata/HomeType.php`
  and sets the config key) — my call, mirrors `hata:content-type`; the builder may defer it if large, say so.
- Common form: title (required; the head's title falls back to it as for a page), body, excerpt, SEO, image,
  publication (status, published at, author), template select, blocks placement. `without()` works as on any type.
  No slug, no address field, no parent.
- Translations: the group of translations as any content type (`entry_groups`); the language card links/creates
  translations. One record per language per site: a second record of type `home` in a language that has one is
  refused (save-time check, `content.form.home_exists`), and a new record joins the existing group (there is one
  group of the type). My call: enforce in `beforeCreate()` under the same lock the save takes (no partial unique
  index: it differs across SQLite/MySQL/PostgreSQL and the lock suffices for an admin-only singleton).
- Permissions: `content.home.view` and `content.home.edit` only (no create/delete as separate rights: creating the
  first record of a language is an edit of the home). Translated in en/uk. Super-admin as usual. Today
  `ContentTypes::ACTIONS` is one constant (`view, create, edit, delete`) for every type: add
  `ContentType::permissionActions(): list<string>` (default the four; HomeType `['view', 'edit']`), read by
  `register()`, the role matrix and `hata:permissions-sync`; `HomeType::can('create')` maps to `edit`, `can('delete')`
  is false. No dead rows in the roles screen. (My call, builder check.)
- `HomeType` is not in `content.types`, so it is not in Site settings' switch list; its `required()` is irrelevant
  and left as is. The key `home` is free: `Panels::RESERVED_IDS` reserves panel ids only, and the admin path
  `admin/content/home` clashes with nothing; Task 2 adds `home` to the keys `ContentTypes::register()` refuses for a
  site's own type.
- No trash, no delete: no Delete action, no bulk actions, `deletionDenial()` always denies. To hide a language's
  home: status Draft.
- Registries: `content.home` exists like any `content.<key>` (form cards, columns are moot). Documented for modules.

### D. Admin

- Menu: "Home page" (`hata::content.home.title`), icon `home`, first in the content group (`navigationSort()`
  lowest), visible with `content.home.view`.
- Index route `admin.content.home.index` (the type's list address) answers with **the form**, not a list:
  - the record in the requested content language (`?locale=`, default: the default content language) exists →
    redirect to its edit page;
  - it does not → the create form for that language, joined to the existing group when there is one (as "add a
    translation" does today). **Nothing is written on GET**; the record exists after the first Save.
  The list route stays registered and answers this way (no new route); the create-for-language form is the
  existing "add a translation" create page with the group preset.
  (Changes my earlier proposal "created when the form is first opened": creating on GET is a write on a read; this
  way the introduction still shows until the first save, which was the point.)
- Saving stays on the page (decision 65); the list redirect after save is the form itself.
- Breadcrumbs/headers: "Home page" + language, no "back to list".

### E. Public `/`

`HomePage` keeps `resolve()` and `steps()`; it no longer reads a setting.

1. Site's own `/` route — unchanged (`isHatasIn()`).
2. **Home record** (`ResourcePage::show(..., home: true)`, `forHome`, `views->home()` already exist and draw the
   chosen page today: the work is swapping the record source): the `home` record in the current language (`Entry::ofType('home')->where('locale', …)->first()`,
   one query, plus its image's) when the home type is registered; when public, drawn by `ResourcePage::show(...,
   home: true)` with canonical and alternates to each language's home. View chain: `template($record)` (code) →
   the admin Template select → the theme's `home.blade.php` → Hata's default record view (`hata::site.page`-like,
   as the chosen page was drawn). Variables: Hata's + `publicViewData($record)`; head through `publicMeta()`.
   Home variants are ordinary theme templates (`templates/home-promo.blade.php`, `templates/home-uk.blade.php`),
   picked by `template($record)` (e.g. by `$record->locale`) or the editor. (My call: same mechanism as every other
   template, no new naming rule.)
3. **Theme home view without a record** (`home.blade.php`, `$record` null) — when the record is missing or not
   public in the language.
4. **Plain home** (some language has a home record, this one has none public) / **Hata introduction** (no home
   record in any language, or the home type is off). The introduction's line "choose a home page in Site settings"
   becomes "fill in the home page" linking to the home form; the admin hint strips likewise.

- Blocks: `BlockContext::home()` carries the home record; blocks placed on the home group show there. The
  placement target `'home'` (`BlockPlacement`, `BlockPlacementCard`) stays the home *place* (whatever draws `/`),
  and keeps working when the home is a record of its own type: Task 3 tests a block placed on `home` on a home with
  a record, a theme view, and the introduction.
- Menus: `MenuLink::home()` unchanged (→ `/` in the language). `MenuResolver`'s `homeGroup` special case goes.
- Sitemap: every active language's home line as today; `lastmod` = the home record's `updated_at` when public, else
  today's fallback; no lines while no home record exists (introduction is `noindex`). The pages exclusion of the
  chosen group goes.
- Cost (asserted, as today): `/` with a home: one `entries` query + image; without the type: none.

**Task 5 (owner, 2026-12-15): the home's templates are files of the theme's `home/` folder.** `home/<key>.blade.php`
are the published home's templates (the form's select lists them, label from the key; `template($record)` and the
editor's choice resolve to `home/<key>`); `templates/` is no longer the home's. A language whose home is not public
(draft, scheduled, no record there while another language has one) draws `home/unpublished/<HomeType::unpublishedTemplate($locale)>`
→ `home/unpublished/default` → `home.blade.php` (`$record` null) → the plain home; the view gets `hint`, `hintUrl`,
`record`/`entry` null. The introduction (no record anywhere, type off) is unchanged. No new query.

### F. Removed

`hata.content.home_page` (config, setting, Site settings field, `UpdateSiteSettings`), `HomePageCard` + view,
the "Home page" badge in the pages list/title column, `PagesType::deletionDenial()/subtreeDenial()` home locks,
`content.form.home_locked`, the 301 from the chosen page's address (`ResourceSource`), `HomePage::id()/includes()/
groupId()`, the `DeleteEntry::purge()` setting clear, the sitemap's chosen-group exclusion. A new migration deletes
the `home_page` settings row (decision 71: no edit of shipped migrations). Unused translation keys removed in both
languages.

### Existing data

Only the demo has data (no real site; no compatibility, memory). The migration only deletes the `home_page`
settings row; the page that was the home stays an ordinary page. The demo copies it into a `home` record by a
one-off script (G).

### G. Demo

Demo free hand: move the chosen page's content into a `home` record per language (a one-off script in the demo,
not in Hata), give the demo's theme a `HomeType` subclass with sectioned fields (hero, features in tabs, CTA aside)
and `home.blade.php` that draws them; delete the old page or keep it as a normal page.

## Calls I made (for the owner to check)

1. Record created on the **first Save**, not on first open (no write on GET); introduction shows until then.
2. A type whose `fields()` has any container owns placement (no auto "Fields"/"For all languages" cards).
3. Home variants are ordinary theme templates (`templates/<key>`), chosen by `template($record)` or the editor.
4. Home permissions: `content.home.view`, `content.home.edit` only; no delete, no trash.
5. Config key `hata.content.home`; `null` switches the home off.
6. `hata:home` generator (deferrable).
7. Lift state hooks for content types only where a test proves they run.
8. Per-type permission actions (`permissionActions()`), so the home has only view/edit rows in the roles screen.
9. No unique index for one home per language: the save lock is enough.

## Plan (4 tasks)

Focused tests per task (own + nearest files), phpstan on touched paths; full 3-DB suites at the end. Subagents:
Opus implementers, Sonnet reviewers; final review Opus.

### Task 1 — Container seam + content-type layout (Opus, Sonnet review)

Design A and B. Files: `src/Forms/Form.php`, `src/Forms/Components/{Section,Tab,Tabs,Field}.php`, a new contract
and walker, `src/Pages/SettingsPage.php`, `src/Content/ContentType.php` (`form()`, `mappedFields()`,
`valueFields()`…), the form views, `src/Support/Content/ContentTypes.php` (register checks). Tests: the `TestGrid`
fixture test; content type with sections/tabs/aside/columnSpan/visibleJs (renders, saves into `fields`/`shared`,
search index still finds a sectioned `searchable()` field); a type without containers renders as before; refusals
still thrown for the kept list; theme settings refusals unchanged. Update `docs/specs/forms.md` (the "where each
method applies" table) and `content.md` (fields()).

### Task 2 — HomeType and admin (Opus, Sonnet review)

Design C, D, F (admin side). `HomeType`, config key, registration, permissions + translations, the index-as-form
behaviour, menu, no delete, one-per-language check, removal of the setting/card/badge/locks/purge clear and the
settings-row migration, `hata:home` generator. Tests: menu item and permissions; index → edit / create-for-language;
nothing written on GET; second record in a language refused; translation joins the group; no delete anywhere;
`home => null` → no menu, no routes; Site settings has no home field.

### Task 3 — Public home (Opus, Sonnet review)

Design E, F (public side). `HomePage` steps, `ResourcePage::show(home: true)` with the home record, template chain,
`publicViewData`/`publicMeta`, blocks context, `MenuResolver`, sitemap, intro/plain-home texts and hint strips,
removal of the 301 and the pages exclusion. Tests: chain order (site route, public record, theme view, plain,
intro); per-language public/draft; template($record) beats editor; theme `home.blade.php` gets `$record` and
`publicViewData`; cost asserts (one query + image; none without the type; `SiteWithoutContentTest`); sitemap lines;
blocks on home.

### Task 4 — Docs, decision, website, demo (inline, me)

Specs (content "The home page", forms, themes "home view", blocks, site-settings, package v0.24.0 notes, theme
guide), decision 112 + its line in CLAUDE.md, website guide, demo migration and demo theme home. Then Opus final
review, 3-DB suites, owner browser pass, ask merge/push/tag v0.24.0.
