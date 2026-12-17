# Widgets (roadmap item 9) — design and plan

Date: 2026-12-16. Status: design approved by the owner 2026-12-16; plan below. Branch `widgets`. Release target v0.27.0 (minor:
the dashboard, the widget base and the generator change with no alias).

## Intent

The dashboard has had registered widgets since v0.4.0 (decision 81): `Hata::dashboard()` per panel, the base class
`Hata\Widgets\Widget` (card, lazy placeholder, error card, one bundled lazy request), Hata's `content` and
`recent-changes`, and `hata:dashboard-widget`. A site still writes every widget from scratch, the dashboard is a
static `Route::view`, and widgets exist only on the dashboard.

The owner's roadmap (2026-12-08, 2026-12-12) asks for ready-made widgets (stats, charts) and for every admin screen
on Hata's shared API (owner 2026-12-12). The owner's rules apply: Filament's names wherever the meaning is the same
(decision 94), the right structure now, before real sites (owner 2026-12-16), everything extendable from code by a
module, and performance first. The owner chose Filament's approach with Chart.js (2026-12-16). Notifications are a
separate release right after this one (owner 2026-12-16).

## Goals

1. **The dashboard is a Hata `Page`** (`Hata\Pages\Dashboard`), on the shared page header and the shared form core.
   A site may have more than one dashboard and may replace the panel's own.
2. **Dashboard filters**: a filters form above the grid; every widget on that dashboard receives its state.
3. **Three ready-made widget types** with Filament's names: `StatsOverviewWidget` (stat tiles with a sparkline),
   `ChartWidget` (Chart.js), `TableWidget` (a table on `Hata\Tables`).
4. **Widgets on other pages**: header and footer widgets of a resource's list, a resource's edit page (the widget
   receives the record) and a Hata page; a module adds its own through a targeted registry.
5. **Filament's widget API**: `getHeading()`, `getDescription()`, `canView()`, `$columnSpan`, `$sort`,
   `$pollingInterval`, `$isLazy`; the dashboard's `getColumns()` and `getWidgets()`.
6. **Hata's own widgets run on the new types**: `content` becomes a `StatsOverviewWidget`, `recent-changes` a
   `TableWidget`. They keep their one query each and must look at least as good as today.
7. The generator becomes `hata:widget` with `--stats`, `--chart`, `--table`.

## Non-goals

- Notifications (the next release).
- A dashboard editor in the browser (dragging, hiding widgets per user). Code first, through git (owner 2026-12-15).
- Widgets on the public site.
- Widgets in a resource's create page (Filament allows it; nothing needs it, and there is no record yet).
- A chart library other than Chart.js, and charts drawn on the server.

## Anti-goals

- **Any cost to a page without widgets.** The Chart.js chunk is loaded only by a page that draws a chart; a list with
  no header widget renders exactly as today, with no extra query and no extra request.
- **A dashboard that waits for its widgets.** Widgets stay lazy in one bundled request by default.
- **Polling by default.** Filament polls stats and charts every 5 s by default; Hata polls only when the widget sets
  `$pollingInterval` (an open dashboard tab must not hit the server every 5 s). A deliberate deviation.
- **A widget that leaks data.** `canView()` and the registry's permission decide what is listed, and a widget's own
  Livewire requests are authorized again (a Livewire request can name any component).
- **Duplicate engines.** The table widget runs on the same table code as resource lists and Hata pages
  (`WithRecordTable`, `TableView`, the list registries), not on its own copy; the filters form runs on the shared form
  core.

## Approaches considered

- **A. Filament's model (chosen by the owner).** Every widget is a Livewire component, a subclass of a ready type;
  the dashboard is a page class; the per-panel registry stays so modules add, hide and reorder by key; charts by
  Chart.js loaded as a lazy chunk. Each widget polls and filters on its own, the table widget reuses `Hata\Tables`,
  the same widget class works on the dashboard and on a resource's page. Cost: one component per widget, which lazy
  bundling already folds into one request.
- **B. Widgets as declarations drawn by one dashboard component.** Fewer components, but no per-widget polling or
  filter, an API unlike Filament's, nowhere for a widget's own logic, and a second way to put widgets on resource
  pages. Rejected: a half step.
- **C. Like A, with charts drawn as SVG on the server.** No JavaScript, but a few chart types, no tooltips, and every
  new type written by Hata. Rejected for charts; kept only for the stat sparkline (below), where it is enough and
  saves loading Chart.js for a stats-only dashboard.

## Design

### Part 1 — the widget base, the dashboard page, the grid, filters

**The base `Hata\Widgets\Widget`** keeps what it has (card frame, lazy placeholder of the card's shape, error card,
`body()` for custom widgets) and takes Filament's names:

| Member | Meaning |
|---|---|
| `protected ?string $heading` / `getHeading(): ?string` | the card's title (was `title()`); a translation key or text |
| `protected ?string $description` / `getDescription(): ?string` | a line under the heading |
| `icon(): ?string` | kept (Hata's own; Filament's widgets have none) |
| `public static function canView(): bool` | whether the current user sees it; default true |
| `protected static ?int $sort` | its order where it is listed by class; default null = 100 |
| `protected int\|string\|array $columnSpan = 1` | `1`…`12`, `'full'`, or per breakpoint `['md' => 2, 'xl' => 1]` |
| `protected ?string $pollingInterval = null` | `'10s'`: `wire:poll.10s`; null: never |
| `protected static bool $isLazy = true` | false renders it in the page's own request |
| `#[Reactive] public array $pageFilters = []` | the dashboard's filter state (`InteractsWithPageFilters`, Filament's name) |
| `public ?Model $record = null` | set on a resource's edit page |

`getHeading()` and `canView()` must stay cheap (the placeholder and the listing call them). `title()` is removed with
no alias.

**The registry.** `DashboardWidget` becomes `DashboardWidget::make(OrdersWidget::class)`, which reads the key (from
the class: `OrdersWidget` → `orders`), `$sort`, `$columnSpan` and `canView()` from the class; the constructor stays
for overrides (`new DashboardWidget(key, component, permission, columnSpan, order)`). `width` (`third`/`half`/`full`)
is replaced by `columnSpan`. `Hata::dashboard()->add()` and `Panel::widgets([...])` accept a class string too.
`Registry` itself does not change.

**The dashboard page.** `Hata\Pages\Dashboard extends Page`: key `dashboard`, served at the panel's root as today
(`admin.dashboard`, through `Panel::route()`), title from `navigation.dashboard`, the greeting as its subheading,
the shared page header with the width toggle. Members, Filament's:

- `getWidgets(): array` — by default the panel's registry (`Hata::currentPanel()->dashboard()->for($user)`); a site's
  second dashboard returns its own classes or entries.
- `getColumns(): int|array` — default `['md' => 2, 'xl' => 3]` (my call: Filament's default is 2; three fits a wide
  admin, and Hata's own widgets are full width anyway).
- `filtersForm(): array` — fields on the shared form core (decision 96), state `filters`, kept in the session per
  dashboard (`$persistsFiltersInSession = true`, Filament's). A new `FormPlace::DashboardFilters` refuses what does
  not fit (media, rich text, repeaters, builders). Empty array: no filters bar.

A site replaces the panel's dashboard by listing its own subclass in `config/hata.php` → `pages` (or the panel's
`pages()`) with key `dashboard`; a second dashboard is any other `Dashboard` subclass with its own key, served as a
Hata page (`admin.pages.<key>`, its menu item and permission). The `Route::view` and `dashboard.blade.php` are deleted.

**The grid** is CSS grid with custom properties (`--hata-cols-md: 3`, `--hata-span-xl: 2`) set inline, read by rules
in `resources/css/app.css` for `sm`, `md`, `lg`, `xl`, `2xl`, so any number from 1 to 12 works without a Tailwind
safelist. Below the first breakpoint given, every widget is full width. One partial draws the grid for the dashboard
and for header and footer widgets.

**Polling** is `wire:poll.<interval>` on the widget's root, never on a placeholder; it does not poll while the tab is
hidden (Livewire's default). **Lazy** widgets stay in one `lazy.bundle` request; a page's header widgets that set
`$isLazy = false` render in the page's request.

### Part 2 — `StatsOverviewWidget` and `ChartWidget`

**`StatsOverviewWidget`**: `getStats(): array` of `Stat`, `protected ?string $heading` optional (no card heading by
default, as Filament), `getColumns(): int` (default up to 3 per row, 4 when there are four stats).

`Stat::make(string $label, string|int|float|Htmlable $value)` with `description()`, `descriptionIcon(icon, position:
'before'|'after')`, `descriptionColor()`, `color()` (`primary`, `success`, `danger`, `warning`, `info`, `gray`),
`icon()`, `chart(array $points)`, `chartColor()`, `url(string, shouldOpenInNewTab: false)`, `extraAttributes()`.
Colours map to classes written out in full in one place. **The sparkline is an inline SVG polyline drawn by the
server** (deviation from Filament, which uses Chart.js: a stats-only dashboard never loads the chart chunk). Each tile
is a link when it has a `url()`.

**`ChartWidget`**: `getType(): string` (`line`, `bar`, `pie`, `doughnut`, `polarArea`, `radar`, `scatter`, `bubble`),
`getData(): array` (Chart.js `labels` and `datasets`), `getOptions(): array|RawJs|null`, `getFilters(): ?array` with
`public ?string $filter` (a select in the card's header, Filament's), `protected ?string $maxHeight`,
`protected ?string $color` (the default dataset colour), `$pollingInterval`, `getHeading()`/`getDescription()`.

- `resources/js/chart.js` is a chunk of its own (`chart.js/auto`, `chart.js` pinned in `package.json`), imported by
  the Alpine component `hataChart` when the first chart starts, as `sortable-core.js` is. A failed import is
  forgotten so the next chart tries again.
- The canvas is `wire:ignore`; the data and options travel as JSON in the component's state, and after a Livewire
  update (filter, poll, page filters) the chart is updated in place (`chart.data = …; chart.update()`), not recreated.
- Datasets without colours take the panel's accent and a fixed palette from the CSS variables; text and grid colours
  follow light and dark, and the chart redraws when `.dark` changes. Animation honours `prefers-reduced-motion`.
- `RawJs::make('…')` (Filament's name) in options passes a function (a tick formatter) to Chart.js.

### Part 3 — `TableWidget`, header and footer widgets, Hata's widgets

**`TableWidget`** mirrors a Hata page's table (decision 90): `$model`, `table(): array` (columns), `getEloquentQuery()`
or `records()`, `defaultSort()`, `recordActions()`, `perPage()` (default 5; `false` for no pagination),
`getRecordUrl(Model)` for the first column's link, the empty state's three methods. It runs on `WithRecordTable`,
`InteractsWithTable` and `TableView`, and its columns compile into the list registries under `widgets.<key>`, so a
module extends it with `Hata::columns('widgets.<key>')`. No search, no filters bar, no bulk actions inside a widget
(Filament's widget table can; nothing needs it and it crowds a card; my call, additive later).

**Header and footer widgets**, Filament's names:

| Where | Methods |
|---|---|
| a Hata `Page` | `getHeaderWidgets(): array`, `getFooterWidgets(): array`, `getHeaderWidgetsColumns()`, `getFooterWidgetsColumns()` |
| a resource's list | `Resource::getHeaderWidgets()`, `getFooterWidgets()` (Hata's list page is generic, so the resource declares them, as with the lifecycle hooks of decision 109) |
| a resource's edit page | `Resource::getRecordHeaderWidgets()`, `getRecordFooterWidgets()` (Hata's names: Filament has these on its own edit page class); each widget receives `$record` |

A widget on a list receives the list's active filters as `$tableFilters` (Filament's `InteractsWithPageTable` idea,
read-only), so a stat can count what the list shows. My call: the filter values only, not the query.

**`Hata::widgets($targets)`** is a new targeted registry (decision 83's shape) with targets `resources.<key>`,
`resources.<key>.record`, `pages.<key>`, `content.<type>`, and entries `WidgetEntry::make(Class)->header()|footer()`
with key, order and permission, so a module puts a stat over the users list without touching `UserResource`.
`hata:admin` lists it like the others.

**Hata's own widgets**: `content` → `StatsOverviewWidget`, a stat per active routable type (label, total, a
description "N published · M drafts", the type's icon, the list's URL), same grouped query; `recent-changes` →
`TableWidget` on `Entry` limited to the visible types, columns title (with type icon), type and language, status
badge, edited time, row link to the edit page, `perPage(false)` with a limit of 8, same one query. Both stay full
width.

### Part 4 — generator, docs, demo

- `hata:widget Orders [--stats|--chart|--table] [--resource=orders]` writes `app/Hata/Widgets/OrdersWidget.php`
  (and a view only for a plain widget), never over a file, and prints the line to register it.
  `hata:dashboard-widget` is removed with no alias.
- A new spec `docs/specs/widgets.md` (linked in CLAUDE.md), the dashboard section of `admin-extensions.md` replaced
  by a pointer, `hata-pages.md` and `resources.md` gain the header and footer widgets, `package.md` lists the renames,
  decision 117 in `docs/decisions.md` and CLAUDE.md's index, a website guide `website/src/content/docs/data/widgets.md`
  (and the reference copy list, if the build needs it).
- The demo gets a stats widget, a line chart with a filter, a table widget and a header widget on one resource list.

## Calls I made (for the owner to check)

1. No polling unless asked (Filament polls every 5 s).
2. The stat sparkline is server-side SVG, so stats never load Chart.js.
3. Dashboard grid default `['md' => 2, 'xl' => 3]` instead of Filament's 2.
4. `title()` → `getHeading()`, `width` → `columnSpan`, `hata:dashboard-widget` → `hata:widget`, no aliases.
5. The table widget has no search, filters bar or bulk actions for now.
6. No widgets on a resource's create page.
7. Hata's two widgets are rebuilt on the new types.

## Constraints

- Flux free only; Tailwind classes Hata's build contains (written out) or CSS variables; `dist/` rebuilt and
  republished to the demo.
- Per-request cost stated in the spec for every widget: the dashboard page itself makes no query; Hata's two widgets
  one query each in the bundled request; a list without widgets is unchanged (asserted by a query-count test).
- Translations in both languages; tests per change; SQLite during tasks, MySQL, PostgreSQL and the browser suite once
  before merge.

## What is left to the builder

- How the filters form shares `InteractsWithForm` with a page's own form (a second form on the core, state path
  `filters`), as long as both are the shared core.
- The exact Chart.js palette and the JSON transport between Livewire and Alpine.
- Whether `StatsOverviewWidget` renders each stat as a component or a partial.

## Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan
> task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** ready-made widgets (stats, charts, tables) with Filament's API, the dashboard as a Hata `Page` with filters,
and widgets in the header and footer of pages, resource lists and edit pages.

**Architecture:** every widget stays a Livewire component extending `Hata\Widgets\Widget`; the ready types are
abstract subclasses of it. The dashboard is `Hata\Pages\Dashboard`, registered by Hata through `Pages::addOwn()` and
served at each panel's root. One grid partial draws widgets wherever they appear. Charts load Chart.js as a lazy chunk.

**Tech stack:** PHP 8.4, Laravel 13, Livewire 4 (`lazy.bundle`, `#[Reactive]`, `wire:poll`), Flux free, Tailwind 4
via vite-plus, Chart.js 4.5 (npm `chart.js`, pinned exact), Pest 5 on Testbench.

**Spec:** this document, the parts above. Read it whole before a task.

### Global constraints

- Filament's names wherever the meaning is the same (decision 94); no aliases for renamed members (no real site yet).
- Flux free only; Tailwind classes written out in full or CSS variables; after any JS or CSS change `npm run build`,
  commit `dist/`, and run `php artisan vendor:publish --tag=hata-assets --force` in `/Users/vitalii/Herd/hata-demo`.
- Every new translation key in `resources/lang/en` and `resources/lang/uk` in the same change.
- Hata never names a site class; `Hata::` is the one entry point.
- Per-request cost: the dashboard's own request makes no query; a page or list without widgets makes the same queries
  as today (assert it); a widget's queries are constant, never per row.
- Tests: during the tasks run only the task's own and nearest test files on SQLite plus `vendor/bin/phpstan analyse`
  on the touched paths and `vendor/bin/pint --test` on them; the full SQLite, MySQL and PostgreSQL suites and the
  browser suite run once in Task 4. Never `pest --parallel`.
- Shipped migrations untouched (this release needs none).
- Commits end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

### Review focus

1. **Changing a dashboard filter after the lazy widgets have loaded** updates every widget on the page (they get the new
   `$pageFilters` through `#[Reactive]`) without a reload. Test in Task 1.
2. **A widget whose `canView()` is false, called directly by a Livewire request**, is refused (403), not rendered.
   Test in Task 1.
3. **A filter value kept in the session that is no longer among the field's options** (an option removed in code) is
   dropped on mount, not passed to the widgets or shown as an error. Test in Task 1.
4. **A sparkline with 0 or 1 points, or with all points equal**, draws a flat line or nothing, never divides by zero.
   Test in Task 2.
5. **A resource list or a Hata page with no widgets** keeps its query count and markup (no empty grid). Test in Task 3.

### File map

| File | Task | Responsibility |
|---|---|---|
| `src/Widgets/Widget.php` (modify) | 1 | base: heading, description, `canView()`, `$sort`, `$columnSpan`, `$pollingInterval`, `$isLazy`, `$pageFilters`, `$record`, `$tableFilters` |
| `src/Widgets/Concerns/InteractsWithPageFilters.php` (create) | 1 | the reactive `$pageFilters` property (used by the base) |
| `src/Widgets/DashboardWidget.php` (modify) | 1 | `make(class)`, `columnSpan`, entry read from the class |
| `src/Widgets/WidgetGrid.php` (create) | 1 | value object: columns + entries, builds the CSS variables of the grid and of each cell |
| `resources/views/partials/admin/widgets/grid.blade.php` (create) | 1 | draws a `WidgetGrid` (lazy bundle or eager, polling) |
| `src/Pages/Dashboard.php` (create) | 1 | the dashboard page |
| `src/Pages/Dashboard/Concerns/HasFiltersForm.php` (create) | 1 | `filtersForm()`, state `filters`, session persistence |
| `resources/views/pages/dashboard.blade.php` (create) | 1 | page header, filters bar, grid |
| `src/Forms/FormPlace.php` (modify) | 1 | `DashboardFilters` case |
| `src/Panels/PanelRoutes.php`, `routes/admin.php`, `src/Pages/Pages.php` (modify) | 1 | root route served by the registered `dashboard` page |
| `resources/views/dashboard.blade.php` (delete) | 1 | replaced |
| `resources/css/app.css` (modify) | 1 | grid rules reading `--hata-cols-*` / `--hata-span-*` |
| `src/Widgets/StatsOverviewWidget.php`, `src/Widgets/StatsOverviewWidget/Stat.php` (create) | 2 | stats type |
| `src/Widgets/Sparkline.php` (create) | 2 | points → SVG polyline path |
| `src/Widgets/ChartWidget.php`, `src/Support/RawJs.php` (create) | 2 | chart type, raw JS in options |
| `resources/js/chart.js` (create), `resources/js/app.js` (modify), `package.json` | 2 | lazy Chart.js chunk, Alpine `hataChart` |
| `src/Widgets/ContentWidget.php` (modify) | 2 | becomes a `StatsOverviewWidget` |
| `src/Widgets/TableWidget.php` (create) | 3 | table type on `WithRecordTable` / `TableView` |
| `src/Widgets/RecentChangesWidget.php` (modify) | 3 | becomes a `TableWidget` |
| `src/Support/Admin/Widgets/WidgetEntry.php`, `PageWidgets.php`, `PageWidgetRegistry.php` (create) | 3 | targeted registry `Hata::widgets()` |
| `src/Hata.php`, `src/Console/Commands/AdminRegistriesCommand.php` (modify) | 3 | entry point, `hata:admin` listing |
| `src/Pages/Page.php`, `src/Resources/Resource.php`, resource list and edit views (modify) | 3 | header and footer widgets |
| `src/Console/Commands/MakeWidget.php` (create, replaces `MakeDashboardWidget.php`), `stubs/widget*.stub` | 4 | `hata:widget` |
| `docs/specs/widgets.md` (create), other specs, `docs/decisions.md`, `CLAUDE.md`, `website/src/content/docs/data/widgets.md` | 4 | docs |

### Task 1: widget base, `DashboardWidget::make()`, the grid, the dashboard page and its filters (subagent, Opus)

**Interfaces:**
- Produces:
  - `Widget::getHeading(): ?string` (reads `protected ?string $heading = null` through `VendorTranslations::label()`),
    `Widget::getDescription(): ?string`, `Widget::icon(): ?string`, `public static function canView(): bool`,
    `public static function getSort(): int` (from `protected static ?int $sort`, null → 100),
    `public function getColumnSpan(): int|string|array`, `public function getPollingInterval(): ?string`,
    `public static function isLazy(): bool`. Public properties `array $pageFilters` (`#[Reactive]`),
    `?Model $record`, `array $tableFilters` (`#[Reactive]`). `title()` removed.
  - `DashboardWidget::make(string $class): DashboardWidget` (key = class basename without `Widget`, kebab case;
    `order` = `getSort()`; `permission` = `fn ($user) => $class::canView()` run as the user; `columnSpan` from a fresh
    instance's `getColumnSpan()`); constructor `(string $key, string $component, string|Closure|null $permission = null,
    int|string|array|null $columnSpan = null, int $order = 100)`; `WIDTHS` and `cellClass()` removed.
    `DashboardWidgets::add()` and `Panel::widgets()` accept `class-string<Widget>` too (wrapped by `make()`).
  - `WidgetGrid::__construct(int|array $columns, list<DashboardWidget> $widgets, array $props = [])` and
    `WidgetGrid::render(): Htmlable` (the partial). `$props` are passed to every widget (`pageFilters`, `record`,
    `tableFilters`).
  - `Hata\Pages\Dashboard`: `key()` → `'dashboard'`, `permission()` → null, `getWidgets(): list<class-string|DashboardWidget>`,
    `getColumns(): int|array` → `['md' => 2, 'xl' => 3]`, `filtersForm(): array` → `[]`,
    `protected bool $persistsFiltersInSession = true`, public `array $filters`.
- Steps:
- [ ] Update `tests/Feature/Widgets/DashboardWidgetsTest.php` to the new API (columnSpan instead of width, `getHeading()`)
  and add: `it('lists a widget registered by its class with its sort, span and canView')`,
  `it('refuses a Livewire request to a widget whose canView is false')` (assert 403),
  `it('draws the grid columns and spans as CSS variables')` (assert `--hata-cols-md:2`, `--hata-span-xl:2` in the HTML),
  `it('polls only when the widget sets a polling interval')` (assert `wire:poll.10s` present / absent).
- [ ] Add `tests/Feature/Widgets/DashboardPageTest.php`: `it('serves the dashboard page at the panel root with no query')`
  (count queries of `GET /admin` = the auth middleware's only, same as before the change: measure first on `main`
  and pin the number), `it('lets a site replace the dashboard by registering its own page with the key dashboard')`,
  `it('serves a second dashboard as a Hata page with its own widgets')`,
  `it('passes the filters form state to every widget and updates them when a filter changes')`
  (Livewire test: set `filters.period` → child widget's `pageFilters` equals `['period' => '30d']`),
  `it('keeps the filters in the session per dashboard')`, `it('drops a kept filter value that is no longer an option')`,
  `it('draws no filters bar when filtersForm is empty')`, `it('serves the dashboard of a second panel')` (Panels suite file
  if the workbench panel lives there).
- [ ] Run them: they fail.
- [ ] Implement the base, `DashboardWidget::make()`, `WidgetGrid` and the partial, the CSS rules (`sm`..`2xl`, spans 1–12
  and `full`; below the first breakpoint a cell spans the whole row), `FormPlace::DashboardFilters` (refuses media,
  rich text, `Repeater`, `Builder`, `MenuItems`), `HasFiltersForm` (a second form on the shared core, state path
  `filters`, session key `hata.dashboard.<panel>.<key>.filters`), `Dashboard` and its view, the root route
  resolving the registered `dashboard` page for the admin and every other panel (`PanelRoutes`), `Pages::addOwn(Dashboard::class)`;
  delete `resources/views/dashboard.blade.php`. Hata's two widgets keep working on the renamed base (`getHeading()`).
- [ ] Run the task's tests, `tests/Feature/DashboardTest.php`, `tests/Feature/Widgets`, `tests/Panels`, the Pages tests:
  pass. PHPStan and Pint on touched paths: clean.
- [ ] Commit: "Widgets: the dashboard is a Hata page with filters; widget base on Filament's names; one widget grid".

### Task 2: `StatsOverviewWidget`, `ChartWidget`, the Chart.js chunk; `content` on stats (subagent, Opus)

**Interfaces:**
- Consumes: Task 1's base and grid.
- Produces:
  - `abstract class StatsOverviewWidget extends Widget`: `abstract protected function getStats(): array` (list of
    `Stat`), `protected function getColumns(): int` (count of stats ≤ 3 → that count, 4 → 4, else 3).
  - `Stat::make(string $label, string|int|float|Htmlable $value): Stat`; fluent `description(?string)`,
    `descriptionIcon(?string $icon, string $position = 'after')`, `descriptionColor(?string)`, `color(?string)`,
    `icon(?string)`, `chart(?array $points)`, `chartColor(?string)`, `url(?string, bool $shouldOpenInNewTab = false)`,
    `extraAttributes(array)`. Colours: `primary`, `success`, `danger`, `warning`, `info`, `gray`; anything else throws
    `InvalidArgumentException` naming the colour.
  - `Sparkline::path(list<int|float> $points, int $width = 100, int $height = 24): ?string` (SVG `points` attribute;
    null for fewer than 2 points; equal points → a flat line at mid height).
  - `abstract class ChartWidget extends Widget`: `abstract protected function getType(): string`,
    `abstract protected function getData(): array`, `protected function getOptions(): array|RawJs|null`,
    `protected function getFilters(): ?array`, `public ?string $filter = null`, `protected ?string $maxHeight = null`,
    `protected ?string $color = null`. An unknown type throws `InvalidArgumentException`.
  - `Hata\Support\RawJs::make(string $js): RawJs` (`Htmlable`).
  - JS: Alpine data `hataChart({type, data, options})`, chunk `resources/js/chart.js` exporting `createChart(canvas, config)`.
- Steps:
- [ ] Tests `tests/Unit/Widgets/SparklineTest.php` (`it('returns null for fewer than two points')`,
  `it('draws equal points as a flat line')`, `it('scales points into the box')`),
  `tests/Feature/Widgets/StatsOverviewWidgetTest.php` (renders label, value, description, icon, link with
  `target="_blank"` when asked, colour classes; rejects an unknown colour; loads no chart script),
  `tests/Feature/Widgets/ChartWidgetTest.php` (renders the canvas with `wire:ignore` and the JSON config; a filter
  select appears only with `getFilters()`; changing `filter` re-renders with the new data; `RawJs` passes through
  unquoted; unknown type throws; `maxHeight` applied), and update `HataWidgetsTest` for `content` as stats (same one
  query, a stat per routable type with "N published · M drafts", link to the list).
- [ ] Run them: they fail.
- [ ] Add `chart.js` 4.5.x (exact) to `package.json`; write the chunk (lazy `import('chart.js/auto')` on the first
  chart, forgotten on failure), `hataChart` (update in place after Livewire morphs, colours from CSS variables, light
  and dark, redraw on `.dark` change, no animation under `prefers-reduced-motion`); implement the PHP classes and
  their views; rebuild `content` on `StatsOverviewWidget`. `npm run build`, commit `dist/`, republish in the demo.
- [ ] Browser test `tests/Browser/ChartWidgetTest.php`: a workbench page with a line chart draws a canvas with a
  non-empty bitmap; changing its filter updates the chart without a new canvas element; a page without a chart never
  requests the chart chunk.
- [ ] Run the task's tests and the browser test (`vendor/bin/pest --testsuite=Browser --filter=ChartWidget`): pass.
  PHPStan and Pint: clean.
- [ ] Commit: "Widgets: StatsOverviewWidget and ChartWidget (Chart.js as a lazy chunk); the content widget on stats".

### Task 3: `TableWidget`, header and footer widgets, `Hata::widgets()`; `recent-changes` on a table (subagent, Opus)

**Interfaces:**
- Consumes: Task 1's grid, base and `$record` / `$tableFilters`.
- Produces:
  - `abstract class TableWidget extends Widget` using `WithRecordTable`, `InteractsWithTable`, `HasListExtensions`:
    `public static string $model`, `abstract public function table(): array`, `public function getEloquentQuery(): Builder`,
    `public function records(): array|Collection|null`, `public function defaultSort(): ?array`,
    `public function recordActions(): array`, `public function perPage(): int|false` (5),
    `public function getRecordUrl(Model $record): ?string`, `emptyStateHeading()`, `emptyStateDescription()`,
    `emptyStateIcon()`; list target `widgets.<key>` (key from the class as in `DashboardWidget::make()`), columns
    compiled into `TableColumns` on first use, once per process.
  - On `Page`: `getHeaderWidgets(): array`, `getFooterWidgets(): array`, `getHeaderWidgetsColumns(): int|array` (2),
    `getFooterWidgetsColumns(): int|array` (2). On `Resource`: the same four for its list and
    `getRecordHeaderWidgets()`, `getRecordFooterWidgets()` for its edit page (widgets receive `record`).
  - `Hata::widgets(string|array $targets): PageWidgets` (a `TargetedRegistry`); `WidgetEntry::make(string $class)`
    with `->header()` (default) / `->footer()`, key, order, permission as `DashboardWidget::make()`. Targets:
    `resources.<key>`, `resources.<key>.record`, `pages.<key>`, `content.<type>`.
- Steps:
- [ ] Tests `tests/Feature/Widgets/TableWidgetTest.php` (renders columns and rows from a query and from `records()`;
  paginates by 5, none with `perPage(false)`; row link from `getRecordUrl()`; row action runs and is authorized;
  `Hata::columns('widgets.latest-orders')` adds a column; query count constant for 1 and 20 rows),
  `tests/Feature/Widgets/PageWidgetsTest.php` (a resource list draws its header and footer widgets and passes its
  active filters as `tableFilters`; an edit page passes `record`; a Hata page draws its header widgets;
  `Hata::widgets('resources.users')->add(WidgetEntry::make(X::class))` shows over the users list, removable by key,
  permission respected; **a list and a page without widgets keep today's query count and draw no grid**; `hata:admin`
  lists `Page widgets [resources.users]`), and update `HataWidgetsTest` for `recent-changes` as a table (8 rows, one
  query, link to the edit page, type icon, language only with several content languages, status badge).
- [ ] Run them: they fail.
- [ ] Implement `TableWidget` (no search, filters bar or bulk actions), the targeted registry and its `hata:admin`
  output, the four plus two methods and the grid in the list, edit and page views (nothing drawn when empty), rebuild
  `recent-changes` on `TableWidget`.
- [ ] Run the task's tests, `tests/Feature/Widgets`, the resource list and edit tests, the Hata pages tests: pass.
  PHPStan and Pint: clean. If any view changed classes, `npm run build`, commit `dist/`, republish in the demo.
- [ ] Commit: "Widgets: TableWidget, header and footer widgets on pages, lists and edit pages, Hata::widgets(); recent changes on a table".

### Task 4: generator, docs, demo, checks (me, inline)

- [ ] `hata:widget Name [--stats|--chart|--table] [--resource=key]` replaces `hata:dashboard-widget` (class
  `MakeWidget`, stubs `widget.stub`, `widget-stats.stub`, `widget-chart.stub`, `widget-table.stub`, a view only for a
  plain widget; `--resource` prints the line for `getHeaderWidgets()` instead of the dashboard). Rewrite
  `MakeDashboardWidgetTest` as `MakeWidgetTest` (each kind writes a class that renders; refuses to overwrite; the two
  flags together are refused).
- [ ] Docs: `docs/specs/widgets.md` (everything above as built, with the per-request costs), pointer in
  `admin-extensions.md`, header and footer widgets in `hata-pages.md` and `resources.md`, `panels.md` (dashboard page),
  `package.md` (renames: `title()` → `getHeading()`, `width` → `columnSpan`, `hata:dashboard-widget` → `hata:widget`,
  the deleted view), decision 117 in `docs/decisions.md` and its line in `CLAUDE.md` (plus the spec link), the
  provider stub's example, `website/src/content/docs/data/widgets.md` and the website's reference copy list.
- [ ] Demo (`/Users/vitalii/Herd/hata-demo`, local commit only): a stats widget, a line chart with a filter, a table
  widget, a header widget on one resource list, a dashboard filter.
- [ ] Browser pass of the demo myself (headless Chrome through PhpStorm's `chrome-devtools`, temporary admin removed
  after): dashboard light and dark, phone width, chart filter and dashboard filter, header widget on the list.
- [ ] Full SQLite, MySQL and PostgreSQL suites in parallel, the browser suite, `composer test`: green.
- [ ] Final whole-branch review on Fable; fix wave; ask the owner before merge, push and tag v0.27.0.
