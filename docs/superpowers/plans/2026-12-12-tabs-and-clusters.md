# Tabs in forms and clusters of pages — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One shared tab mechanism at each level: `Tabs`/`Tab` inside any `Hata\Forms\Form` (one form, one Save), and clusters of `Hata\Pages\Page`s shown as tabs (each tab its own page); a theme's settings, Maintenance, Blocks and Site settings moved onto them.

**Architecture:** `Tabs`/`Tab` are layout components of the form tree, like `Section`: the form walks the tree for its fields, rules and state, and one shared partial draws it, switched by Alpine. Fields with a value per language become a form-core feature, so a theme's settings page is an ordinary `InteractsWithForm` form. A `Cluster` is a class a page names in `cluster()`; the `Pages` registry knows each page's cluster, routes nest under the cluster's segment, the menu shows one entry per cluster, and the app layout draws the cluster's tab bar (`<x-hata::admin.tabs>`, the one tab bar component of the admin).

**Tech Stack:** PHP 8.4+, Laravel 13, Livewire 4, Flux 2.22 free, Alpine (via Livewire), Tailwind 4 (vite-plus build to `dist/`), Pest 5 on Testbench, PHPStan level 7.

**Spec:** `docs/superpowers/specs/2026-12-12-tabs-and-clusters-design.md` (approved 2026-12-12). Read it before any task.

## Global Constraints

- Filament 5 names: `Tabs::make(?string $label = null)->tabs(array)`, `->vertical(bool $condition = true)`, `->activeTab(int $tab)` (1-based), `->persistTabInQueryString(?string $key = null)` (default key `tab`), `->contained(bool $condition = true)`; `Tab::make(string $label)->icon(?string)->badge(string|int|Closure|null)->badgeColor(string)->schema(array)->id(string)`; `Cluster` with `key()`, `title()`, `navigationIcon()`, `navigationGroup()`, `navigationSort()`, `subNavigationPosition(): SubNavigationPosition` (`Top` default, `Start`; no `End`), `maxContentWidth()`, `contentAlignment()`; `Page::cluster(): ?string` (a `Cluster` class name), `Page::slug(): string` (default `key()`).
- A label is a translation key or plain text, read through `VendorTranslations::label()` like `Section`.
- `Section` keeps holding fields only. `Tabs` is not `aside()`-able. `Tabs`/`Tab` are refused in a content type's `fields()` (place `FormPlace::ContentType`).
- `translatable()` (a value per content language) is allowed in `FormPlace::ThemeSettings` and `FormPlace::Page`; still refused in `Resource` and `ContentType` (decision 99's row-per-language is the resource way).
- One tab bar component for the admin: `<x-hata::admin.tabs>`; after this plan no admin view draws its own `flux:navbar`/`flux:navlist` as tabs.
- Page keys stay unique; route names stay `admin.pages.<key>`; a page in a cluster is served at `<admin path>/<cluster key>/<page slug>`; the cluster's address `<admin path>/<cluster key>` (route `admin.clusters.<cluster key>`) redirects to the first tab the user may open, 403 when none. Cluster keys and page keys share one space of first segments with `Pages::RESERVED`.
- Maintenance: `MaintenanceCluster` key `maintenance`, icon `wrench-screwdriver`, group `administration`, sort 40; pages `maintenance-actions` (slug `actions`), `maintenance-journal` (`journal`), `maintenance-logs` (`logs`), permission `maintenance.run`; routes `admin.pages.maintenance-actions.run` (`POST admin/maintenance/run`), `admin.pages.maintenance-logs.chunk` (`GET admin/maintenance/logs/{key}`).
- No extra query or file read for a form without tabs, a page outside a cluster, or a cluster page beyond the page's own cost (state the cost per request in the specs).
- `Hata\Pages\BrowserCalls::ACTIONS`: every new public method a view calls on a `Page` is added there, with a test.
- Every new `hata::` key in `resources/lang/en` and `resources/lang/uk`. Specs updated in the same commit as the code. `dist/` rebuilt and committed with any `resources/css`/`resources/js` change, then `php artisan vendor:publish --tag=hata-assets --force` in `/Users/vitalii/Herd/hata-demo`.
- No compatibility shims: renamed routes, keys, methods and the theme-settings behaviour change are listed under "Renamed in 0.15.0" in `docs/specs/package.md`.
- Tests: focused per task (`vendor/bin/pest <paths>`), `vendor/bin/pint --test`, `composer types:check`; the full suite on SQLite/MySQL/PostgreSQL only at the end, one database at a time (parallel runs share `Storage::fake` folders).
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Work on branch `tabs-and-clusters`.

## Review Focus

1. **A failed Save whose error is in a closed or nested tab**: the user must see where it is. Expected: the tab (and its outer tab) carries an error mark, the first such tab opens, the page scrolls to the field; the mark is right after the Livewire morph. Test in Task 2.
2. **A field the user may not see, or a module's `remove()`, empties a tab**: expected the tab disappears, and a `Tabs` with no tab left disappears; no empty bar. Test in Task 1.
3. **A cluster where the user may open only some pages**: expected the hidden tabs are not drawn, the cluster's address redirects to the first allowed one, a direct hit on a forbidden tab is 403, and the menu entry is current on every tab. Test in Task 6.
4. **A theme's settings saved with one Save after the manifest changed** (a field removed, a tab added, values of fields no longer declared in the row): expected the declared fields are stored, the others kept as `ThemeSettings::put()` keeps them today, no error. Test in Task 4.
5. **A label that slugs to nothing** (`Tab::make('Ціни')` slugs fine, but `Tab::make('—')` or two tabs with the same label) under `persistTabInQueryString()`: expected a stable unique id (the index when the slug is empty or repeated, unless `id()` is set), and an unknown `?tab=` value opens the first tab. Test in Task 2.

---

### Task 1: `Tabs` and `Tab` in the form tree

**Files:**
- Create: `src/Forms/Components/Tabs.php`, `src/Forms/Components/Tab.php`
- Modify: `src/Forms/Form.php` (constructor accepts `Tabs`; `declaredFields()`, `arrange()` walk the tree; `layout()` holds `Field|Section|Tabs`; `groups()` returns tab groups too; new `tabPaths(): array<string, list<string>>`, field name → list of tab ids outer to inner)
- Modify: `src/Resources/ResourceForm.php`, `src/Resources/Resource.php`, `src/Pages/Page.php`, `src/Support/Content/*` or wherever content `fields()` are checked (refuse `Tabs` in `FormPlace::ContentType` with a message naming the type), `src/Forms/Concerns/InteractsWithForm.php` (types only, if it walks components)
- Modify: `docs/specs/forms.md` (Tabs/Tab section; the "not yet in Hata" row loses `Tabs`)
- Test: `tests/Feature/Forms/TabsTest.php`

**Interfaces:**
- Produces: `Tabs::make(?string $label = null): static`, `tabs(array $tabs): static` (only `Tab`, else `InvalidArgumentException` "The tabs [label] hold Tab components only."), `vertical(bool $condition = true): static`, `activeTab(int $tab): static`, `persistTabInQueryString(?string $key = null): static` (`$key ?? 'tab'`), `contained(bool $condition = true): static`, public readonly-ish props `tabs: list<Tab>`, `isVertical`, `activeTab` (int, default 1), `queryKey: ?string`, `isContained` (default true); `Tab::make(string $label): static`, `icon(?string)`, `badge(string|int|Closure|null)`, `badgeColor(string)` (Flux badge colors), `schema(array)` (accepts `Field`, `Section`, `Tabs`; anything else `InvalidArgumentException`), `id(string)` (`/\A[a-z0-9]+(-[a-z0-9]+)*\z/` else `InvalidArgumentException`), `labelText(): string`, `components: list<Field|Section|Tabs>`; `Tabs::ids(): list<string>` (each tab's `id()`, else `Str::slug(labelText())`, else `(string) index+1` when empty or repeated); `Form::tabPaths()`.

- [ ] **Step 1: Write the failing tests** in `TabsTest.php`:
  - `it('lists the fields of every tab, nested ones too, in order')`: a page form `[TextInput a, Tabs[Tab x[TextInput b, Section s[TextInput c]], Tab y[Tabs[Tab z[TextInput d]]]]]` → `fields()` names `['a','b','c','d']`; `rules()` has keys `data.a` … `data.d`.
  - `it('drops a field the form does not keep, then an empty tab, then empty tabs')`: narrow with the resource's per-field visibility (or a module `remove()` through `ResourceForm`) so `d` is gone → `layout()` has no tab `z` and no inner `Tabs`; tab `y` gone too.
  - `it('refuses a non-Tab in tabs(), an unknown item in schema(), aside on Tabs, Tabs in a section, and Tabs in a content type')`: each `InvalidArgumentException` (or the registration refusal of that place) with the owner named.
  - `it('gives each tab a stable id')`: labels `'Prices'`, `'Prices'`, `'—'`, `Tab::make('SEO')->id('seo-meta')` → `['prices', '2', '3', 'seo-meta']`.
  - `it('maps each field to its tab path')`: the tree above → `tabPaths()['d'] === ['y','z']`, `['a']` absent.
  - `it('keeps a form without tabs exactly as before')`: the existing `tests/Feature/Forms` and `tests/Feature/Pages` form tests stay green (run them).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Forms/TabsTest.php` — fails (classes missing).
- [ ] **Step 3: Implement** the classes and the tree walk; the narrowing rule is the one `arrange()` applies to sections today (a container that held fields but keeps none is dropped), applied bottom-up.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Pages tests/Feature/Resources` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Forms: Tabs and Tab in the form tree`.

### Task 2: Drawing tabs: `<x-hata::admin.tabs>`, the form partial, Alpine, error marks

**Files:**
- Create: `resources/views/components/admin/tabs.blade.php` (the one tab bar: props `items` — list of `['id','label','icon','badge','badgeColor','href'?,'current'?,'errors'?]`, `vertical` bool, `label` (aria), `name` (data-test prefix); horizontal = scrolling row with an underline on the current item (today's `flux:navbar` look), vertical = side list from `md` up (today's `flux:navlist` look) and the scrolling row below `md`; an item with `href` is a link with `wire:navigate`, otherwise a button that sets Alpine state `open`)
- Create: `resources/views/partials/admin/forms/tabs.blade.php` (one `Tabs` of a form: the bar + one panel per tab with `x-show`, panels drawing their components through `partials/admin/forms/fields` recursively; `data-test="form-tabs-<first id>"`, `data-test="form-tab-<id>"`, `data-tab-errors="<n>"`)
- Modify: `resources/views/partials/admin/forms/fields.blade.php` (a `Tabs` item in the layout draws `forms/tabs`; `Form::groups()` gives it as a group of its own)
- Modify: `resources/js/record-form.js` (or a new `resources/js/form-tabs.js` imported by `app.js`): Alpine `formTabs({ ids, active, queryKey })` — open tab from `?<queryKey>=` (unknown → the `activeTab`), write it back with `history.replaceState` on switch, on `record-form-invalid` open the first tab whose `data-tab-errors` > 0 (outer first) before `scrollToError()`; state kept across morph
- Modify: `src/Forms/Form.php` (`tabErrors(MessageBag $errors): array<string, int>`, tab id → count of errors of its fields, nested tabs counted into their outer tab)
- Modify: `resources/lang/{en,uk}/forms.php` (aria label of the bar, the error mark's screen-reader text)
- Modify: `docs/specs/forms.md` (drawing, query key, error marks, cost: no request to switch, every field in the DOM)
- Build: `npm run build`, commit `dist/`, republish in the demo
- Test: `tests/Feature/Forms/TabsRenderTest.php`

**Interfaces:**
- Consumes: Task 1 (`Tabs`, `Tab`, `Tabs::ids()`, `Form::tabPaths()`).
- Produces: `<x-hata::admin.tabs :items :vertical :label :name />` (used by Tasks 4, 6, 8); `Form::tabErrors(MessageBag): array<string,int>`.

- [ ] **Step 1: Write the failing tests** (Livewire tests on a fixture page `tests/fixtures/Pages/TabbedFormPage.php` with the Task 1 tree and a fixture resource form with one `Tabs` `vertical()`):
  - `it('draws every tab panel with its fields in one form')`: `assertSeeHtml('data-test="form-tab-x"')` … for every id; each field's `data-test="field-<name>"` present once; one `<form id="page-form"`.
  - `it('marks the tabs that hold an error after a failed save, outer tabs included')`: `d` required and empty → `call('save')` → HTML has `data-test="form-tab-y"` … `data-tab-errors="1"` and tab `z` `data-tab-errors="1"`, tab `x` `data-tab-errors="0"`; `record-form-invalid` dispatched.
  - `it('passes the query key, the active tab and the ids to the browser')`: `persistTabInQueryString('section')`, `activeTab(2)` → the `formTabs` config JSON in the HTML holds `"queryKey":"section"`, `"active":"..."` (id of tab 2), `"ids":[...]`.
  - `it('draws a vertical bar as a list from md up')`: the resource form's bar carries the vertical markup marker (`data-tabs-vertical`).
  - `it('draws a badge and a contained frame')`: `Tab::make('x')->badge(fn () => 3)` → the bar item shows `3`; `contained()` (default) draws the panels inside one card frame, `contained(false)` draws them bare (the sections inside keep their own cards).
  - Review Focus 5: two tabs labelled the same and one `'—'` → ids `prices`, `2`, `3` in the HTML.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Forms/TabsRenderTest.php` — fails.
- [ ] **Step 3: Implement**; then `npm run build`, `git status dist/` shows the rebuilt files; republish in the demo.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Pages tests/Feature/Resources` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Forms: tabs drawn by one tab bar, switched in the browser, with error marks`.

### Task 3: Fields with a value per language in the form core

**Files:**
- Modify: `src/Forms/Components/Field.php` (`problemIn()`: `translatable()` allowed in `ThemeSettings` and `Page`; the message for the other places unchanged in meaning)
- Modify: `src/Forms/Form.php` (for a `translatable()` field: `stateFor()` gives `locale => value` for every content language (missing → the field's default), `rules()` gives `data.<name>.<locale>` per language with the field's rules, `attributeLabels()` gives "<label> (<language>)", `dehydrate()` keeps the map; `richTextNames()`/`editorImageIds()`/`mediaIds()` walk the map)
- Modify: `resources/views/partials/admin/forms/fields.blade.php` (a translatable field draws one input per content language with `model` `data.<name>.<locale>`, `locale` the language's code, `fieldLabel` "<label> · <language name>"; the markup moved from `resources/views/livewire/admin/themes/settings.blade.php`, today's look)
- Modify: `src/Forms/Concerns/InteractsWithForm.php` if the language list or labels need a hook (`formLanguages(): list<Language>`, default the content languages from `ContentLocales`)
- Modify: `docs/specs/forms.md` (`translatable()` row: theme settings and page forms)
- Test: `tests/Feature/Forms/TranslatableFieldsTest.php`

**Interfaces:**
- Consumes: Task 1 tree walk (a translatable field inside a tab works the same).
- Produces: per-language state `data.<name>.<locale>`; `InteractsWithForm::formLanguages()` (if added).

- [ ] **Step 1: Write the failing tests** (fixture page form with `TextInput::make('slogan')->translatable()->required()` inside a `Tab`, two content languages `uk` default and `en`):
  - `it('draws one input per content language')`: `wire:model` `data.slogan.uk` and `data.slogan.en` present, labels carry the language names.
  - `it('validates each language')`: empty `en` → error on `data.slogan.en` with the attribute "Slogan (English)" (the label pattern the theme page uses today).
  - `it('fills and returns the map')`: `fill(['slogan' => ['uk' => 'А']])` → state `['uk' => 'А', 'en' => <default>]`; `getState()` returns the map.
  - `it('still refuses translatable() in a resource and a content type')`: registration refusals unchanged.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Forms/TranslatableFieldsTest.php` — fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Forms tests/Feature/Pages tests/Feature/Themes` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Forms: fields with a value per language in theme settings and page forms`.

### Task 4: A theme's settings on the shared form, one Save

**Files:**
- Modify: `src/Livewire/Admin/ThemeSettingsPage.php` (uses `InteractsWithForm`; builds `Form::make($components, FormPlace::ThemeSettings, "the theme [{$key}]")` from the manifest: a list → the fields; a tab map → one `Tabs` with a `Tab` per manifest tab (`id` = the manifest key, label and icon from the manifest, the icon dropped when Flux lacks it as today), `persistTabInQueryString('tab')`; `mount()` fills from `ThemeSettings::all()`; `save()` validates the whole form and calls `ThemeSettings::put($theme, $this->form->getState())`; editor images and media usages through the form core; drop `openFields()`, `tabs()`, the `tab` URL property, its own labels and rules)
- Modify: `src/Themes/ThemeSettings.php` (`rules()`/label helpers that only the page used are removed or reused by the form core; `put()` unchanged)
- Modify: `resources/views/livewire/admin/themes/settings.blade.php` (keeps the header, notes and back link; the form is `{{ $this->form }}`; its own tab bar, field loop, Save button and leave modal removed — the shared form partial brings Save, leave guard and Ctrl/Cmd+S)
- Modify: `docs/specs/themes.md` (settings: one form, one Save, tabs from the manifest; `?tab=` still opens a tab), `docs/decisions.md` is Task 8's
- Test: `tests/Feature/Admin/Themes/ThemeSettingsPageTest.php`, `tests/Feature/Themes/ThemeSettingsTest.php` (every assertion kept except "Save stores only the open tab", which becomes "Save stores every tab")

**Interfaces:**
- Consumes: Tasks 1–3.
- Produces: the theme settings page on `InteractsWithForm`; `?tab=<manifest key>` opens that tab.

- [ ] **Step 1: Move the tests**: the per-tab save test becomes `it('saves every tab with one Save')` (values in two tabs changed → both stored in `theme.<key>`); add `it('opens the tab named in the address')` (`?tab=footer` → config `"active":"footer"`); Review Focus 4: `it('keeps the stored values of fields the manifest no longer declares')` (row holds `old_field`, manifest lacks it → after Save the row still has it, as `put()` merges today); translatable fields keep their per-language assertions.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Admin/Themes tests/Feature/Themes` — the changed tests fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin/Themes tests/Feature/Themes tests/Feature/Forms` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Themes: settings on the shared form, one Save over the manifest's tabs`.

### Task 5: Clusters: the class, the registry, routes and the lock

**Files:**
- Create: `src/Pages/Cluster.php` (abstract; `key()` default `Str::kebab(Str::beforeLast(class_basename(static::class), 'Cluster'))`, `title()` abstract, `navigationIcon()` default `'squares-2x2'`, `navigationGroup()` default `'data'`, `navigationSort()` default 100, `subNavigationPosition()` default `SubNavigationPosition::Top`, `maxContentWidth(): ?string` and `contentAlignment(): ?string` default null)
- Create: `src/Pages/SubNavigationPosition.php` (enum `Top`, `Start`)
- Modify: `src/Pages/Page.php` (`cluster(): ?string` default null, `slug(): string` default `$this->key()`, validated like a key)
- Modify: `src/Pages/PageEntry.php` (`cluster: ?Cluster`, `path(): string` = `<cluster key>/<slug>` or `<key>`)
- Modify: `src/Pages/Pages.php` (`add()` resolves the cluster once per class (`clusters(): array<string, Cluster>`, `pagesOf(string $clusterKey): list<PageEntry>` ordered by `navigationSort()`), refusals: cluster class not a `Cluster`; cluster key equal to a page key, a reserved segment or another cluster class's key; two pages of one cluster with one slug; own-lock extended: `modify()` cannot change an own page's cluster, `addOwnCluster(string $class)` (`@internal`) locks a Hata cluster's key for good)
- Modify: `routes/admin.php` (a cluster page's route at `path()`; one route per cluster `admin.clusters.<key>` at `<cluster key>` → redirect to the first page the user may open via `Pages::allows()`, else 403; the takenSegments check covers cluster keys)
- Modify: `docs/specs/hata-pages.md` (clusters: declaring, routes, refusals, the lock, cost)
- Test: `tests/Feature/Pages/ClustersTest.php`, fixtures `tests/fixtures/Pages/Clusters/{ReportsCluster,SalesReportPage,StockReportPage}.php`

**Interfaces:**
- Produces: `Hata\Pages\Cluster`, `Hata\Pages\SubNavigationPosition`, `Page::cluster(): ?string`, `Page::slug(): string`, `PageEntry::$cluster`, `PageEntry::path()`, `Pages::clusters()`, `Pages::pagesOf(string)`, `Pages::addOwnCluster(string)`, route `admin.clusters.<key>`.

- [ ] **Step 1: Write the failing tests**:
  - `it('serves a cluster page under the cluster segment and keeps its route name')`: `route('admin.pages.sales-report')` ends with `/admin/reports/sales`.
  - `it('redirects the cluster address to the first tab the user may open')`: user with only `stock-report.view` → `GET /admin/reports` redirects to `/admin/reports/stock`; no permission for any → 403 (Review Focus 3, part).
  - `it('refuses a cluster that is not a Cluster, a cluster key taken by a page or a reserved segment, and two pages with one slug')`.
  - `it('refuses moving Hata own pages between clusters and taking a Hata cluster key')` (with `addOwnCluster` on a fixture, as the own-page tests do).
  - `it('lets a module add a page to another cluster')`: a module provider adds a page with `cluster()` naming the fixture cluster → served at `/admin/reports/<slug>`.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Pages/ClustersTest.php` — fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Pages tests/Feature/Admin` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Pages: clusters (Cluster, cluster(), slug()), routes under the cluster, the lock`.

### Task 6: A cluster's menu entry, tab bar, width, and the generators

**Files:**
- Modify: `src/Providers/ResourcesServiceProvider.php` (`registerAdminMenu()`: pages in a cluster get no item; one `AdminMenuItem` per cluster, key = the cluster key, label `title()`, icon/group/sort from the cluster, route `admin.clusters.<key>`, permission = the user may open any of its pages, `activePattern` matching every page route of the cluster and their sub-routes)
- Modify: `src/Pages/Concerns/GuardsPage.php` (when the page has a cluster, share the tab bar data with the layout: the cluster, its pages the user may open as `<x-hata::admin.tabs>` items with `href` and `current`, and the position)
- Modify: `resources/views/layouts/app/sidebar.blade.php` (above `{{ $slot }}`, inside the content width: draws `<x-hata::admin.tabs>` from the shared data when it has two or more items; `Start` puts the bar as a side list beside the slot)
- Modify: `src/Support/Admin/ContentWidth.php` (page → cluster → panel config)
- Modify: `resources/views/components/admin/page-header.blade.php` (with a cluster, the cluster's title above the page title, as Filament's breadcrumb)
- Create: `src/Console/Commands/MakeCluster.php` (`hata:cluster {name}` writes `app/Hata/Clusters/<Name>Cluster.php`), stub `stubs/cluster.stub`; Modify: `src/Console/Commands/MakePage.php` (`--cluster=` writes `cluster()` returning that class)
- Modify: `docs/specs/hata-pages.md`, `docs/specs/admin-menu.md`, `docs/specs/package.md` (commands)
- Test: `tests/Feature/Pages/ClusterNavigationTest.php`, `tests/Feature/Console/MakeClusterTest.php`

**Interfaces:**
- Consumes: Task 5 (`Pages::clusters()`, `pagesOf()`, `PageEntry::path()`), Task 2 (`<x-hata::admin.tabs>`).
- Produces: menu item key = cluster key; the layout's cluster bar.

- [ ] **Step 1: Write the failing tests**:
  - `it('shows one menu entry per cluster, current on every tab')` (`Hata::menu()` tree for a super-admin: an item `reports`, no `pages.sales-report`; on `/admin/reports/stock` the item is current).
  - `it('draws only the tabs the user may open, and no bar for one')` (Review Focus 3): user with both permissions sees `data-test="cluster-tab-sales-report"` and `…stock-report`; with one, no `data-test="cluster-tabs"`; direct `GET /admin/reports/sales` without permission → 403.
  - `it('draws the bar beside the page for Start')`, `it('takes the width from the page, then the cluster')`.
  - `it('writes a cluster and a page in it')`: `hata:cluster Reports` → file with `class ReportsCluster extends Cluster`; `hata:page Sales --cluster=Reports` → `cluster()` returns `ReportsCluster::class`.
  - The cost: `it('builds the bar without a query')` (`DB::enableQueryLog()` around rendering a cluster page vs the same page outside the cluster: equal count).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Pages/ClusterNavigationTest.php tests/Feature/Console/MakeClusterTest.php` — fails.
- [ ] **Step 3: Implement**; `npm run build` if the layout adds classes; commit `dist/`; republish in the demo.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Pages tests/Feature/Admin tests/Feature/Console` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Pages: a cluster's menu entry and tab bar, width, hata:cluster`.

### Task 7: Maintenance as a cluster of three pages

**Files:**
- Create: `src/Livewire/Admin/Maintenance/MaintenanceCluster.php`, `MaintenanceActionsPage.php`, `MaintenanceJournalPage.php`, `MaintenanceLogsPage.php`, `Concerns/MaintenancePageBasics.php` (the shared last-run banner, run confirmation, `authorize('maintenance.run')` kept), from `src/Livewire/Admin/MaintenancePage.php` (deleted); the logic moves per tab verbatim
- Create: `resources/views/admin/maintenance/{actions,journal,logs}.blade.php` from `resources/views/admin/maintenance/index.blade.php` (deleted); the hand-made tab bar goes (the cluster draws it)
- Modify: `src/HataServiceProvider.php` (`OWN_PAGES` = the three pages; `addOwnCluster(MaintenanceCluster::class)`)
- Modify: `routes/admin.php` (run → `admin.pages.maintenance-actions.run` at `maintenance/run`; chunk → `admin.pages.maintenance-logs.chunk` at `maintenance/logs/{key}`)
- Modify: `src/Http/Controllers/Admin/MaintenanceRunController.php` (redirect to `admin.pages.maintenance-actions`, else back), `MaintenanceLogChunkController` if it names routes
- Modify: `src/Pages/BrowserCalls.php` (no change expected: Maintenance's actions are declared on its own classes; confirm with a test)
- Modify: `docs/specs/maintenance.md`
- Test: `tests/Feature/Admin/Maintenance/*` moved to the new pages and routes, every assertion kept; plus `it('redirects /admin/maintenance to the Actions tab')`, `it('keeps the run route when a module removes the Actions page')`

**Interfaces:**
- Consumes: Tasks 5–6.
- Produces: routes `admin.clusters.maintenance`, `admin.pages.maintenance-actions|journal|logs`, `admin.pages.maintenance-actions.run`, `admin.pages.maintenance-logs.chunk`.

- [ ] **Step 1: Move the tests** to the new names; add the two new ones.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Admin/Maintenance` — fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin tests/Feature/Pages` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Maintenance: a cluster of three pages`.

### Task 8: Blocks and Site settings on the shared tab bar; decision, docs, demo

**Files:**
- Modify: `resources/views/partials/admin/blocks/tabs.blade.php` (draws `<x-hata::admin.tabs>` with the two links; same `data-test` names)
- Modify: `resources/views/livewire/admin/settings/edit.blade.php` (its `flux:navbar` + `flux:navlist` become one `<x-hata::admin.tabs vertical>`; same `data-test` names, same `?tab=` links) — the page itself moves in roadmap item 5
- Modify: `docs/decisions.md` (decision 102: tabs in forms and clusters of pages; the owner's choices with dates and quotes from the spec; decision 86's per-tab save superseded for a theme's settings; Filament names and deviations: `Top`/`Start` only, instance methods, `Section` holds no tabs), `CLAUDE.md` (index line 102; bullets: Forms and fields — `Tabs`/`Tab`, translatable in page forms; Hata pages — clusters, `hata:cluster`; Themes — settings on the shared form; Maintenance routes), `docs/specs/package.md` ("Renamed in 0.15.0": maintenance routes and keys, the theme settings one-Save change, `ThemeSettingsPage` methods removed, `hata:cluster`, `hata:page --cluster`), `docs/specs/blocks.md`, `docs/specs/site-settings.md`
- Modify (demo, `/Users/vitalii/Herd/hata-demo`): `CompanyProfilePage` form uses `Tabs` (two tabs, one field `translatable()`); `QuoteReportPage` and `CatalogOverviewPage` join a demo `ReportsCluster`; commit in the demo repo
- Test: `vendor/bin/pest tests/Feature/Admin/Blocks tests/Feature/Admin/Settings tests/Feature/Localization tests/Feature/Package`; `npm --prefix website run build`

- [ ] **Step 1: Change the two tab bars**; their existing tests stay green unchanged.
- [ ] **Step 2: Write the docs** above.
- [ ] **Step 3: Demo**: the three demo pages return 200 for the super-admin; `/admin/reports` redirects to the first tab.
- [ ] **Step 4: Run** the tests above — pass; pint, types clean; `grep -rn "flux:navbar\|flux:navlist" resources/views` lists only the sidebar menu and `<x-hata::admin.tabs>` itself.
- [ ] **Step 5: Commit** `Decision 102: tabs in forms and clusters of pages` (and the demo commit in its repo).
