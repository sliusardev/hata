# Themes and Maintenance as Hata pages, array records, card grids and record actions — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One table engine for every admin table: array records, a card grid, record actions declared in code; Themes and Maintenance rebuilt on `Hata\Pages\Page`.

**Architecture:** Pages compile `table()`/`filters()`/`recordActions()` into the targeted list registries under `pages.<key>` (as resources do under `resources.<key>`) and use the same `HasListExtensions` machinery as the resource list. Array records are filtered, sorted and sliced as arrays, then wrapped in an unsaved `Hata\Tables\Record` by cloning a prototype. One renderer (`{{ $this->table }}`) draws rows or cards for pages and the resource list.

**Tech Stack:** PHP 8.4+, Laravel 13, Livewire 4, Flux 2.22 free, Tailwind 4 (vite-plus build to `dist/`), Pest 5 on Testbench, PHPStan level 7.

**Spec:** `docs/superpowers/specs/2026-12-12-pages-on-hata-api-design.md` (approved 2026-12-12). Read it before any task.

## Global Constraints

- Filament 5 names for every site-facing method: `records()`, `contentGrid()`, `recordActions()`, `recordClasses()`, `Action::make()->label()->icon()->color()->url()->openUrlInNewTab()->action()->requiresConfirmation()->modalHeading()->modalDescription()->modalSubmitActionLabel()->visible()->hidden()->authorize()->button()->link()->iconButton()`, `Stack::make()->space()`, `Split::make()->from()`, `Column::grow()`, `ImageColumn::imageHeight()/imageWidth()/square()/circular()/defaultImageUrl()`, `TextColumn::weight()/size()/color()`.
- The record type in site code is always `Model` (`fn (Model $record)`); array records are `Hata\Tables\Record` instances.
- `contentGrid(): array|string|null` — `['sm'…'2xl' => 1–12]` or `'cards'`; `cardWidth(): ?string`, default `config('hata.panel.card_width')` = `'22rem'`; a width matches `/\A\d+(\.\d+)?(rem|px|em|ch)\z/`, else `InvalidArgumentException` naming the owner.
- Record actions go to the "⋮" menu unless `button()`/`link()`/`iconButton()` (decision 35 by default).
- No extra query or file read for a table that uses none of the new features ([[performance-first]]).
- Every new `hata::` translation key in both `resources/lang/en` and `resources/lang/uk`.
- Specs updated in the same commit as the code they describe (CLAUDE.md rule); `dist/` rebuilt and committed with any `resources/css` or `resources/js` change, then `php artisan vendor:publish --tag=hata-assets --force` in `/Users/vitalii/Herd/hata-demo`.
- No compatibility shims: renamed routes and methods are renamed everywhere, listed under "Renamed in 0.14.0" in `docs/specs/package.md`.
- Tests: focused per task (`vendor/bin/pest <paths>`), plus `vendor/bin/pint --test` and `composer types:check` on the task's files; the full suite on SQLite/MySQL/PostgreSQL only at the end.
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Work on branch `pages-on-hata-api`.

## Review Focus

1. **A record key that is a string** (`'@builtin'`, `'aurora'`, a ULID) reaching `confirmRowAction`/`runRowAction`, `wire:key`, `data-test` and the checkbox value: today they take `int $id`. Expected: string and int keys both work; a forged key that is not a record answers 404. Test in Task 1 and Task 3.
2. **The record disappears between render and click** (a theme folder deleted, a row deleted by another admin). Expected: a danger toast "This record no longer exists", the table redrawn, no exception page. Test in Task 3.
3. **A page's action closure using `$this`** (state, `redirectRoute()`, `Flux::toast`) — it must act on the live component serving the request, not the instance the registry keeps. Test in Task 3 (a fixture page whose action sets a public property and redirects).
4. **An array table and the address**: `?sort=`, `?dir=`, `?filter[...]=`, `?page=` with values that are not columns/options or beyond the last page. Expected: ignored like on a database table (default order, page clamped by the paginator). Test in Task 2.
5. **Hata's own pages after a site's `remove()`/`modify()`**: the public preview strip still posts to `admin.pages.themes.preview.stop`; a `modify()` changing `themes`'/`maintenance`' permission is refused. Test in Task 7.

---

### Task 1: Pages on the list registries (`pages.<key>` targets) and string record keys

Refactor only: a page's table behaves as today, but through the machinery the resource list uses.

**Files:**
- Modify: `src/Support/Admin/Registry/TargetedRegistry.php` (targets `pages.*`, `pages.<key>`; chain `['pages.*', 'pages.<key>']`; `validTargets()` text)
- Modify: `src/Pages/Pages.php` (`add()` compiles `table()` and `filters()` into `Hata::columns("pages.{$key}")`/`Hata::filters(...)`, as `Resources::register()` does at `src/Resources/Resources.php:199-205`)
- Modify: `src/Pages/Page.php` (use `HasListExtensions`; drop its own `listFilters`/`listFilterOptions`/`activeFilters`/`isFiltered`/`clearFilters`/`updatedFilters` where the trait has them; `target(): string` = `'pages.'.$this->key()`; computed `records` renamed `getTableRecords()`; implement `listContext()`, `recordQuery()`, `forgetList()`, `authorizeList()`)
- Modify: `src/Livewire/Admin/Concerns/HasListExtensions.php` (`int $id` → `int|string $key` in `confirmRowAction`, `runRowAction`, `recordFor`, `$rowActionId`; new `protected function findListRecord(int|string $key): ?Model` defaulting to `$this->recordQuery()->whereKey($key)->first()`, used by `recordFor()` and `rowActionDialog()`)
- Modify: `src/Livewire/Admin/ResourceListPage.php` (its `confirmRowAction` override takes `int|string`)
- Modify: `resources/views/partials/admin/lists/row-actions.blade.php` (key passed with `Js::from($record->getKey())`, not a bare int)
- Modify: `resources/views/partials/admin/page.blade.php`, `tests/fixtures/views/livewire/makers-index.blade.php` (`getTableRecords()`)
- Modify: `docs/specs/hata-pages.md`, `docs/specs/admin-extensions.md` (targets `pages.*`/`pages.<key>`; a module extends a page's table)
- Test: `tests/Feature/Pages/PagesTest.php`, `tests/Feature/Admin/Lists/RowActionsTest.php`, `tests/Feature/Admin/Registry/*` (the target test)

**Interfaces:**
- Produces: targets `pages.*`, `pages.<key>`; `Page::target(): string`; `Page::getTableRecords(): LengthAwarePaginator` (computed); `HasListExtensions::findListRecord(int|string $key): ?Model`; `confirmRowAction(string $key, int|string $id)`, `runRowAction(string $key, int|string $id)`.

- [ ] **Step 1: Write the failing tests**
  - `it('compiles a page\'s columns and filters under pages.<key>')`: register `ReportsPage` fixture; `Hata::columns()->resolve('pages.reports')->keys()` equals the fixture's column names in order; same for filters.
  - `it('lets a module add a column to a page table')`: `Hata::columns()->on('pages.reports')->add(TableColumn …)` → the page renders the column header.
  - `it('accepts pages.* and pages.<key> as targets')` and the unknown-target message lists them.
  - `it('runs a row action on a record with a string key')`: a fixture model with a string key (or the `Record` stub from a test-local array page is Task 2 — here use a workbench model with `$keyType = 'string'` if one exists, else a test migration in the test) and a `RowAction::handler` registered on its list; `Livewire::test(...)->call('runRowAction', 'touch', 'abc')` runs the handler; `'nope'` → 404.
  - The existing `PagesTest` and page table tests pass unchanged except for the `records` → `getTableRecords()` rename.
- [ ] **Step 2: Run them to see the new ones fail**: `vendor/bin/pest tests/Feature/Pages tests/Feature/Admin/Lists tests/Feature/Admin/Registry` — the new tests fail (unknown target / TypeError on string key).
- [ ] **Step 3: Implement** the files above. `Page::listContext()` returns `new ListContext($this->target(), null)`; `recordQuery()` = `getEloquentQuery()`; `authorizeList()` re-runs the page's guard (`GuardsPage`). Keep `Page::tableColumns()` only if still used by `<x-hata::admin.table>`; otherwise the page reads `$this->listColumns`.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Pages tests/Feature/Admin tests/Feature/Resources` — all pass; `vendor/bin/pint --test`, `composer types:check` clean.
- [ ] **Step 5: Commit** `Pages: tables on the list registries (pages.<key>), string record keys`.

### Task 2: Array records (`records()`, `Hata\Tables\Record`)

**Files:**
- Create: `src/Tables/Record.php` (`class Record extends Model`: no table, `$guarded = []`, `public $timestamps = false`, `save()`/`update()`/`delete()`/`push()`/`forceDelete()` throw `LogicException` "A record of an array table cannot be saved: save it where its data comes from."; `static function fromArrays(array $rows, class-string<Record> $class): Collection` clones one prototype per call, `setRawAttributes($attributes, true)`, sets the key name `'key'` → the array key, `exists = false`; key type `string` unless every key is an int)
- Modify: `src/Livewire/Admin/Concerns/WithRecordTable.php` (new `tableRecordsFrom(array|Collection $rows, array $columns, int $perPage, ?array $defaultSort, array $activeFilters, string $recordClass): LengthAwarePaginator`: filters → chosen sortable column or `$defaultSort` → slice via `LengthAwarePaginator` with the current page → wrap the slice only)
- Modify: `src/Tables/Filters/Filter.php` (+ `TableFilter` gets an optional `applyToCollection` closure: select = equal to option, toggle = truthy/falsy, date = range on `Date::parse`, relation = none)
- Modify: `src/Pages/Page.php` (`public function records(): array|Collection|LengthAwarePaginator|null { return null; }`; `getTableRecords()` branches: `records()` null → the query as today; a paginator → its items wrapped; else `tableRecordsFrom()`; `defaultSort()` with `records()` returns `null` by default (array order); `findListRecord()` for an array page looks the key up in `records()` (or the current page of a returned paginator))
- Modify: `src/Pages/Pages.php` (refusals at `add()` for a page with `records()` declared, detected by `ReflectionMethod` declaring class ≠ `Page`: `$model` set and not a subclass of `Record`; a relation filter; a `counts()` column or a related (`a.b`) column — each `InvalidArgumentException` naming the page and the part)
- Modify: `docs/specs/hata-pages.md` (section "A table of an array")
- Test: `tests/Feature/Pages/ArrayRecordsTest.php`, fixture `tests/fixtures/Pages/ArrayReportPage.php` (+ a `Record` subclass with `$casts = ['released' => 'date', 'stars' => 'integer']`)

**Interfaces:**
- Consumes: Task 1's `Page` on `HasListExtensions`, `findListRecord()`.
- Produces: `Hata\Tables\Record`; `Page::records(): array|Collection|LengthAwarePaginator|null`; `WithRecordTable::tableRecordsFrom(...)`; `TableFilter::$applyToCollection`.

- [ ] **Step 1: Write the failing tests** in `ArrayRecordsTest.php`:
  - draws the array rows in array order, keys as record keys (`list-row-aurora` present);
  - `?sort=name&dir=desc` sorts by the column value, nulls last, ties by key; `?sort=unknown` → array order (Review Focus 4);
  - `perPage()` 2 over 5 rows: page 2 has rows 3–4, `?page=99` shows the paginator's empty last-page behaviour as a database table does;
  - a `SelectFilter` and a `TernaryFilter` narrow the rows; a forged `filter[x]=y` is ignored;
  - a paginator returned by `records()` is used as is (its total in the header count), items wrapped;
  - `Record::save()` throws `LogicException`; the page's `Record` subclass casts (`released` is a Carbon, a `TextColumn::make('released')->date()` draws it);
  - refusals: `$model = Machine::class` with `records()`, a relation filter, `counts()`, `maker.name` — each throws at `Hata::pages()->add()` with the page class in the message;
  - wrapping 1000 rows by `Record::fromArrays()` creates the prototype once (assert by a static counter in a test subclass's constructor: 1 call).
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Pages/ArrayRecordsTest.php` — fails (no `records()`).
- [ ] **Step 3: Implement** the files above.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Pages tests/Feature/Admin/Lists` — pass; pint, types clean.
- [ ] **Step 5: Commit** `Pages: tables of array records (records(), Hata\Tables\Record)`.

### Task 3: Record actions (`Action`, `recordActions()`)

**Files:**
- Create: `src/Tables/Actions/Action.php` (the builder of the Global Constraints list; `toRowAction(Page|Resource $owner, int $order): RowAction`; default label `hata_pages.<key>.actions.<name>` / `hata_resources.<key>.actions.<name>`, overridable by `label()`; `color()` accepts `primary`, `danger`, null)
- Modify: `src/Support/Admin/Lists/RowAction.php` (new: `?Closure $action` (in-process handler), `?Closure $hidden`, `string $display` = `'menu'|'button'|'link'|'icon'`, `?string $color`, `?string $modalHeading`, `string|Closure|null $modalDescription`, `?string $modalSubmitActionLabel`, `?string $ownerClass` (the page class whose live instance closures are rebound to); `isInline(): bool`; `allows()` also evaluates `hidden`/`visible` closures)
- Modify: `src/Livewire/Admin/Concerns/HasListExtensions.php` (`runRowAction`: a closure handler is called as `Closure::bind($closure, $this, $this::class)` when `$action->ownerClass` is a `Page` subclass and `$this instanceof $action->ownerClass`, else unbound; the result: string → success toast, `RedirectResponse`/`Redirector` → `$this->redirect($url, navigate: true)`; a record not found → danger toast `hata::common.actions.record_gone` + `forgetList()` instead of 404 (Review Focus 2); a forged action name stays 404; dialog texts take `modalHeading`, closure `modalDescription($record)`, `modalSubmitActionLabel`)
- Modify: `src/Pages/Page.php`, `src/Resources/Resource.php` (`public function recordActions(): array { return []; }` returning `list<Action>`)
- Modify: `src/Pages/Pages.php`, `src/Resources/Resources.php` (compile `recordActions()` into `Hata::rowActions($target)` at registration, order from 200 in declaration order; a resource action named like one of Hata's own row action keys on that target is refused with `ResourceRegistrationException`)
- Modify: `resources/views/partials/admin/lists/row-actions.blade.php` (menu items skip inline actions), create `resources/views/partials/admin/lists/inline-actions.blade.php` (flux buttons: `button` = `flux:button size="sm"` with `variant="primary"` for `color('primary')`, `danger` variant for danger; `link` = `variant="ghost"`; `icon` = `flux:button size="sm" variant="ghost" :icon square` with `aria-label`; url actions as `href` with `wire:navigate` unless new tab), drawn in the table's last cell before the "⋮" (`partials/admin/lists/records.blade.php`)
- Modify: `resources/lang/{en,uk}/common.php` (`actions.record_gone`)
- Modify: `docs/specs/hata-pages.md`, `docs/specs/resources.md`, `docs/specs/admin-extensions.md` (record actions, inline display, closure handler, `$this` rebinding, refusal of Hata's own keys)
- Test: `tests/Feature/Tables/RecordActionsTest.php`, fixtures `tests/fixtures/Pages/ActionsPage.php` (array records + actions) and an action on `tests/fixtures/Resources/*` (one resource fixture gets `recordActions()`)

**Interfaces:**
- Consumes: Tasks 1–2 (targets, `findListRecord()`, string keys, `records()`).
- Produces: `Hata\Tables\Actions\Action`; `RowAction::isInline()`, `RowAction::$display`, `$color`; `Page::recordActions()`, `Resource::recordActions()`; the partial `partials/admin/lists/inline-actions` with variables `record`, `context`, `actions` (list of inline `RowAction`).

- [ ] **Step 1: Write the failing tests** in `RecordActionsTest.php`:
  - a menu action appears in "⋮", a `button()` action appears inline (`data-test="row-action-<name>-<key>"` outside the menu);
  - `visible(fn)` false / `hidden(fn)` true → not drawn, and `call('runRowAction', …)` on it → 403;
  - `authorize('ability')` checked per record;
  - `requiresConfirmation()->modalHeading('X')->modalDescription(fn (Model $r) => "Delete {$r->name}?")` → `confirmRowAction` opens the dialog with those texts; `runPendingRowAction` runs it;
  - the closure's `$this` is the live page: the fixture action sets `$this->ran = $record->getKey()` and the test asserts `->assertSet('ran', 'aurora')`; another action `return redirect()->route('admin.dashboard')` → `assertRedirect` (Review Focus 3);
  - returned string → success toast; thrown `ProtectedActionException` → danger toast;
  - the record vanished (array page's `records()` no longer has the key; a resource row deleted) → danger toast "record_gone", no exception (Review Focus 2); a forged action name → 404;
  - a resource's `recordActions()` named `edit` → registration refused; a module `Hata::rowActions()->on('pages.actions')->remove('preview')` removes a page action.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Tables/RecordActionsTest.php` — fails.
- [ ] **Step 3: Implement** the files above.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Tables tests/Feature/Pages tests/Feature/Admin/Lists tests/Feature/Resources` — pass; translation parity test passes; pint, types clean.
- [ ] **Step 5: Commit** `Tables: record actions declared in code (Action, recordActions())`.

### Task 4: One renderer: `{{ $this->table }}` for pages and the resource list

**Files:**
- Create: `src/Tables/TableView.php` (`final class TableView implements Htmlable`: built by the component with the variables `partials/admin/lists/table` takes today (`columns`, `records`, `context`, `sortBy`, `direction`, `selectable`, `searchable`, `rowUrl`, `rowLabel`, `rowBelow`, `filtered`, `empty*`, `emptyTrash`) plus `grid` (null until Task 5), `recordClasses`; `toHtml()` renders `hata::partials.admin.lists.table`)
- Create: `src/Tables/Concerns/InteractsWithTable.php` (`__get('table')` → `$this->makeTableView()`, as `InteractsWithForm` serves `form`; abstract `protected function makeTableView(): TableView`)
- Modify: `src/Pages/Page.php` (uses it; `makeTableView()` from its list state); `resources/views/partials/admin/page.blade.php` (draws `{{ $this->table }}` when the page has columns)
- Modify: `src/Livewire/Admin/ResourceListPage.php` (uses it; `makeTableView()` holds the variables now in `resources/views/livewire/admin/resources/index.blade.php`); that view draws `{{ $this->table }}`
- Modify: `resources/views/partials/admin/lists/table.blade.php` (draws `partials/admin/lists/action-confirm` so every user of the renderer has the dialogs)
- Modify: `src/Pages/Page.php`, `src/Resources/Resource.php` (`recordClasses(): ?Closure` returning `Closure(Model): string|array|null`, default null; the row gets the classes via `flux:table.row :class`)
- Modify: `docs/specs/hata-pages.md`, `docs/specs/resources.md` (`{{ $this->table }}`, `recordClasses()`)
- Test: `tests/Feature/Tables/TableViewTest.php`; the existing `tests/Feature/Resources/*List*` tests, `tests/Feature/Pages/*`, `tests/Feature/Admin/Lists/*` must pass unchanged

**Interfaces:**
- Consumes: Tasks 1–3.
- Produces: `TableView`, `InteractsWithTable`, `makeTableView(): TableView`, `recordClasses(): ?Closure` on `Page` and `Resource`.

- [ ] **Step 1: Write the failing tests**: a page with its own view that prints `{{ $this->table }}` shows its rows, filters, inline actions and the dialog markup; `recordClasses()` adds the class to the row of the matching record only.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Tables/TableViewTest.php` — fails.
- [ ] **Step 3: Implement**.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Tables tests/Feature/Pages tests/Feature/Resources tests/Feature/Admin` — all pass (the resource list's behaviour unchanged: tabs, trash, search, bulk bar, translations chips, delete modal).
- [ ] **Step 5: Commit** `Tables: one renderer ({{ $this->table }}) for pages and the resource list`.

### Task 5: Card grid (`contentGrid()`, `cardWidth()`, `Stack`/`Split`) and the column options cards need

**Files:**
- Create: `src/Tables/Columns/Layout/Stack.php`, `Split.php` (`make(array $components)`, `Stack::space(int 1|2|3)`, `Split::from('sm'|'md'|'lg'|'xl')`; both hold columns and nested layouts; `Column::grow(bool $grow = true)` added to `Column`)
- Create: `src/Tables/ContentGrid.php` (value object resolved from `contentGrid()` + `cardWidth()` + `config('hata.panel.card_width')`; `classes(): string` for breakpoints (`grid gap-5` + `grid-cols-1` + `sm:grid-cols-N` …), `style(): ?string` for `'cards'` (`grid-template-columns: repeat(auto-fill, minmax(min(100%, W), W))`); refusals: unknown breakpoint, a count outside 1–12, a bad width, a string other than `'cards'`)
- Modify: `src/Pages/Page.php`, `src/Resources/Resource.php` (`contentGrid(): array|string|null` = null, `cardWidth(): ?string` = null); `table()` may return `Stack`/`Split` besides columns: compiled to the registry as their columns plus a layout tree kept on the owner's `TableView`; a layout component with `contentGrid()` null → `InvalidArgumentException` at registration ("layout components need contentGrid()")
- Modify: `config/hata.php` (`panel.card_width` => `'22rem'`, with the comment), `src/Support/Config/HataConfig.php` if it lists panel keys
- Create: `resources/views/partials/admin/lists/grid.blade.php` (cards: `recordClasses`, checkbox top-left when selectable, "⋮" top-right when the list has menu actions, the layout tree or the columns one per line without labels, the first text column linked by `rowUrl`, `rowBelow` under it, inline actions in a right-aligned footer; pagination and the empty state as in `records.blade.php`); `table.blade.php` picks `grid` or `records` and, in grid mode, draws a sort select (sortable columns' labels) and an asc/desc toggle button in the toolbar, calling `sortBy` and setting `dir`
- Create: `resources/views/partials/admin/lists/card-column.blade.php` (one column's value in a card: same readers as `column-cell`, no `flux:table.cell`)
- Modify: `src/Tables/Columns/ImageColumn.php` + `resources/views/partials/admin/resources/columns/image.blade.php` (state numeric → media as now; a string URL (`http://`, `https://`, `/`) → `<img loading="lazy" decoding="async">`; `imageHeight(string|int)`, `imageWidth(string|int)`, `square()`, `circular()`, `defaultImageUrl(string)`, `placeholder(string $icon, ?string $text)`; Task 6's full-width 3:2 card image is `->imageWidth('100%')->imageHeight('auto')->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])` — the builder may replace this with a smaller API if it draws the same)
- Modify: `src/Tables/Columns/TextColumn.php` (`weight('medium'|'semibold'|'bold')`, `size('xs'|'sm'|'base'|'lg')`, `color('gray'|'primary'|'danger'|'success'|'warning')` for text; compiled to classes on the value)
- Modify: `resources/css/app.css` (`@source inline(...)` safelist for `{sm,md,lg,xl,2xl}:grid-cols-{1..12}` and the column text classes); `npm run build`; commit `dist/`; republish in the demo
- Modify: `docs/specs/hata-pages.md`, `docs/specs/resources.md`, `docs/specs/package.md` (config `panel.card_width`)
- Test: `tests/Feature/Tables/ContentGridTest.php`, `tests/Unit/Tables/ContentGridTest.php`, `tests/Feature/Tables/ImageColumnTest.php`

**Interfaces:**
- Consumes: Task 4's `TableView`, Task 3's inline actions partial.
- Produces: `contentGrid()`, `cardWidth()`, `ContentGrid`, `Stack`, `Split`, `Column::grow()`, the ImageColumn and TextColumn options above, config `hata.panel.card_width`.

- [ ] **Step 1: Write the failing tests**:
  - unit: `['md' => 2, 'xl' => 3]` → classes contain `grid-cols-1 md:grid-cols-2 xl:grid-cols-3`; `'cards'` with `cardWidth()` null and config `'22rem'` → style `minmax(min(100%, 22rem), 22rem)`; `cardWidth('18rem')` wins; `'3xx'`, `['md' => 13]`, `['xs' => 2]`, `'grid'` → `InvalidArgumentException` naming the owner;
  - feature: a page with `contentGrid()` draws `data-test="list-grid"` and one `data-test="card-<key>"` per record, no `<table>`; the sort select lists only sortable columns and `?sort=name&dir=desc` orders the cards; a resource with `contentGrid()` and a bulk action draws a checkbox per card and the bulk bar; translation chips under the title; trash tab works; a `Stack`/`Split` in a page without `contentGrid()` is refused at registration;
  - ImageColumn: a URL state draws `<img src="…">`, a null state with `placeholder('swatch', 'No screenshot')` draws the placeholder; a media id still draws the thumbnail (existing tests).
- [ ] **Step 2: Run** the three test files — fail.
- [ ] **Step 3: Implement**; `npm run build`; republish assets in the demo.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Unit/Tables tests/Feature/Tables tests/Feature/Pages tests/Feature/Resources` — pass; pint, types clean; `git status dist/` shows the rebuilt files.
- [ ] **Step 5: Commit** `Tables: card grid (contentGrid(), cardWidth(), Stack/Split), image URLs, text options`.

### Task 6: Themes as a `Page`

**Files:**
- Modify: `src/Livewire/Admin/ThemesPage.php` (`final class ThemesPage extends Page`; `key()` `themes`, `title()` `__('hata::themes.title')`, `navigationIcon()` `swatch`, `navigationGroup()` `administration`, `navigationSort()` 35, `permission()` `themes.manage`; `records()` from today's `themes()` with `@builtin` first (fields: `name`, `meta`, `description`, `screenshot`, `builtin` bool, `active` 'ok'|'broken'|null, `problem`, `problem_kind` 'broken'|'failed'|null, `fallbacks`, `settings_url`, `previewable`, `activatable`); `perPage()` 1000; `table()`: `ImageColumn::make('screenshot')` (placeholder: the Hata logo for `@builtin` via a `ViewColumn`-drawn placeholder or the swatch + "No screenshot"), `Split::make([TextColumn::make('name')->weight('semibold'), TextColumn::make('active')->badge()…])`, `TextColumn::make('meta')->size('sm')->color('gray')`, `TextColumn::make('description')->size('sm')->wrap()`, `ViewColumn::make('problem')->view('hata::partials.admin.themes.card-status')`; `contentGrid()` `'cards'`; `recordClasses()` accent ring for `active === 'ok'`; `recordActions()`: `settings` (url, `button()`), `preview` (`button()`, `action` → `ThemePreview::start()` then the redirect `ThemePreviewController::store` does today), `activate` (`button()->color('primary')->requiresConfirmation()`, heading/description/submit from `hata::themes.confirm.*`, built-in text for `@builtin`; `action` → today's `activate()` with `'@builtin'` → `''`); `mount()` keeps `forgetUnusable()` and `?activate=` → `confirmRowAction('activate', $key)`; `render()` → `view('hata::admin.themes.index')`)
- Delete: `resources/views/livewire/admin/themes/index.blade.php`; Create: `resources/views/admin/themes/index.blade.php` (page header + width toggle, preview and active-theme callouts, `{{ $this->table }}`, the empty note, the asset-links card — markup moved from the deleted SFC), `resources/views/partials/admin/themes/card-status.blade.php` (problem callout or fallbacks list or "covers all", from the old card)
- Modify: `routes/admin.php` (remove the `themes` Livewire route; rename `themes/{key}` → `admin.pages.themes.settings`, preview DELETE → `admin.pages.themes.preview.stop`; drop the POST start route and `ThemePreviewController::store` if Preview no longer uses them)
- Modify: every `route('admin.themes.…')` (`ThemesPage`, `ThemePreviewController`, `blocks/positions.blade.php`, `themes/settings.blade.php`, `partials/site/theme-preview-strip.blade.php`, tests)
- Modify: `src/Pages/Pages.php` (`RESERVED` without `themes`/`maintenance` after Task 7 — do `themes` here; Hata's own pages are added in `HataServiceProvider` before `config('hata.pages')`; `modify()` of `themes`/`maintenance` that changes `permission` throws `InvalidArgumentException` "The permission of Hata's own page [themes] cannot be changed.")
- Modify: `src/HataServiceProvider.php` (remove the hand-made `themes` menu item; register `ThemesPage` in `Pages`); `src/Pages/PageEntry.php`/menu building so the item is current on `admin.pages.<key>` and `admin.pages.<key>.*`
- Modify: `docs/specs/themes.md`, `docs/specs/hata-pages.md` (Hata's own pages; extra routes `admin.pages.<key>.*`)
- Test: `tests/Feature/Admin/Themes/ThemesPageTest.php`, `ThemeSettingsPageTest.php`, `tests/Feature/Themes/ThemePreviewTest.php` (moved to the new routes and actions; every existing assertion kept), `tests/Feature/Pages/PagesTest.php`

**Interfaces:**
- Consumes: Tasks 1–5.
- Produces: route names `admin.pages.themes`, `admin.pages.themes.settings`, `admin.pages.themes.preview.stop`; Hata's own pages registered first; the permission lock.

- [ ] **Step 1: Move the tests** to the new routes and to actions (`call('confirmRowAction', 'activate', 'aurora')`, `call('runPendingRowAction')`, `call('runRowAction', 'preview', 'aurora')`), keeping every assertion of today; add: the cards are drawn by the grid (`data-test="list-grid"`, `card-@builtin` first); `Hata::pages()->remove('themes')` → no `admin.pages.themes` route, `route('admin.pages.themes.preview.stop')` still resolves and the public preview strip renders (Review Focus 5); `Hata::pages()->modify('themes', fn ($e) => $e->with(permission: null))` throws; a site page keyed `themes` is refused.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Admin/Themes tests/Feature/Themes` — fail.
- [ ] **Step 3: Implement**.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin tests/Feature/Themes tests/Feature/Pages tests/Feature/Blocks` — pass; pint, types clean. Open https://hata.test/admin/themes in the browser: the page looks as before (cards 22rem, screenshot, badge, fallbacks, buttons, accent ring) — screenshot both themes, light and dark.
- [ ] **Step 5: Commit** `Themes: a Hata page on the shared table (cards, record actions)`.

### Task 7: Maintenance as a `Page`

**Files:**
- Create: `src/Livewire/Admin/MaintenancePage.php` (`final class MaintenancePage extends Page`: the properties, constants, methods and computeds of the SFC's class moved verbatim, `key()` `maintenance`, `title()` `__('hata::maintenance.title')`, icon `wrench-screwdriver`, group `administration`, sort 40, `permission()` `maintenance.run`, `render()` → `view('hata::admin.maintenance.index')`)
- Delete: `resources/views/livewire/admin/maintenance/index.blade.php`; Create: `resources/views/admin/maintenance/index.blade.php` (its markup)
- Modify: `routes/admin.php` (remove the Livewire route; rename run → `admin.pages.maintenance.run`, logs → `admin.pages.maintenance.logs.chunk`), `MaintenanceRunController`, the view, tests
- Modify: `src/Pages/Pages.php` (`RESERVED` without `maintenance`), `src/HataServiceProvider.php` (menu item removed; page registered after `ThemesPage`)
- Modify: `docs/specs/maintenance.md`
- Test: `tests/Feature/Admin/Maintenance/*` moved to the new names; add `remove('maintenance')` keeps the run route; `modify()` of its permission refused

**Interfaces:**
- Consumes: Task 6's registration of Hata's own pages and the permission lock.
- Produces: `admin.pages.maintenance`, `admin.pages.maintenance.run`, `admin.pages.maintenance.logs.chunk`.

- [ ] **Step 1: Move the tests** to the new names and class; add the two new ones.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/Admin/Maintenance` — fail.
- [ ] **Step 3: Implement**; PHPStan now reads the moved logic — fix what it reports.
- [ ] **Step 4: Run** `vendor/bin/pest tests/Feature/Admin tests/Feature/Pages` — pass; pint, `composer types:check` clean. Open https://hata.test/admin/maintenance: tabs, journal, log viewer, a run.
- [ ] **Step 5: Commit** `Maintenance: a Hata page`.

### Task 8: Decision, index, renames, demo

**Files:**
- Modify: `docs/decisions.md` (decision 101, wording from the spec's "Docs" section, with the date, the owner's choice of B and the reasons, the Filament deviations, decision 35 kept by default, the card width option)
- Modify: `CLAUDE.md` (index line 101; the "Hata pages" bullet: `records()`, `Record`, `{{ $this->table }}`, `contentGrid()`/`cardWidth()`, `recordActions()`, Hata's own pages `ThemesPage`/`MaintenancePage`; the "Themes" bullet's page names and routes)
- Modify: `docs/specs/package.md` ("Renamed in 0.14.0": `admin.themes.*` → `admin.pages.themes*`, `admin.maintenance*` → `admin.pages.maintenance*`, `Page::$records` → `getTableRecords()`, `confirmRowAction`/`runRowAction` key type; the config key `panel.card_width`)
- Modify (demo, `/Users/vitalii/Herd/hata-demo`): its pages (`QuoteReportPage`, `CatalogOverviewPage`, `CompanyProfilePage`) still work; one demo resource or page switches to `contentGrid(['md' => 2, 'xl' => 3])` as the showcase; commit in the demo repo
- Test: `vendor/bin/pest tests/Feature/Localization tests/Feature/Package` (parity, shipped files ASCII), then the website build `npm --prefix website run build` if the sync touches the changed specs

- [ ] **Step 1: Write the docs** above.
- [ ] **Step 2: Run** the tests above — pass.
- [ ] **Step 3: Commit** `Decision 101: Hata's own pages are Pages; array records, card grids, record actions` (and the demo commit in its repo).
