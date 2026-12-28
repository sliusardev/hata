# Widgets

> The admin address is `config('hata.panel.path')`; `/admin` stands for it. Design and plan:
> `docs/superpowers/specs/2026-12-16-widgets-design.md`; the reasons are decision 117 in `docs/decisions.md`
> (v0.27.0). The site developer's guide is "Widgets" on the documentation site.

A widget is a Livewire component, a subclass of `Hata\Widgets\Widget`, drawn in a cell of a widget grid: on a
dashboard (`Hata\Pages\Dashboard`), or over and under any other admin screen (header and footer widgets). Hata ships
four ready kinds with Filament's names, `StatsOverviewWidget`, `ChartWidget` and `TableWidget`, and one of its own,
`NoticeWidget`. A site or a module writes a subclass, lists it on a dashboard (`Hata::dashboard()`, a dashboard's
`getWidgets()`) or on a screen (a resource's or a page's `getHeaderWidgets()`, `Hata::widgets()`), and writes one
with `php artisan hata:widget`.

Deliberate deviations from Filament, each for a reason in decision 117: a widget polls only when it sets
`$pollingInterval` (Filament polls stats and charts every 5 s); a stat's sparkline is SVG drawn by the server
(Filament draws it with Chart.js), so a page of stats never loads the chart script; the dashboard grid has 2 columns
from `md` and 3 from `xl` (Filament: 2); a table widget has no search, filters bar or bulk actions; `icon()` and
`NoticeWidget` are Hata's own.

## The widget base: `Hata\Widgets\Widget`

| Member | Meaning |
|---|---|
| `protected ?string $heading` / `getHeading(): ?string` | the card's title: a translation key or text (through `VendorTranslations::label()`), null for none |
| `protected ?string $description` / `getDescription(): ?string` | a line under the heading, as `$heading` |
| `icon(): ?string` | a Flux icon in a tinted square by the heading (Hata's own; Filament's widgets have none); null by default. Keep it a constant: the placeholder calls it too, and it is not guarded (a throwing `icon()` fails the page's request) |
| `public static function canView(): bool` | whether the signed-in user sees it; true by default. Asked when the widget is listed and on every request of it, so it must stay cheap (a permission check, no query) |
| `protected static ?int $sort` / `static getSort(): int` | its order where it is listed by its class; null is 100 |
| `protected int\|string\|array $columnSpan = 1` / `getColumnSpan()` | the grid columns it takes: `1` to `12`, `'full'`, or per breakpoint (`['md' => 2, 'xl' => 1]`; `sm`, `md`, `lg`, `xl`, `2xl`). Read from a fresh instance when the widget is listed by its class |
| `protected ?string $pollingInterval = null` / `getPollingInterval()` | `'10s'`, `'500ms'`: `wire:poll.<interval>` on the card's root; null never polls. Anything else (`/\A[1-9]\d*(ms\|s)\z/` fails) throws an `InvalidArgumentException` naming the widget (left out and logged outside `local`/`testing`). The placeholder never polls; Livewire does not poll a hidden tab |
| `protected static bool $isLazy = true` / `static isLazy()` | true loads it right after the page, in the grid's one bundled request; false renders it in the page's own request |
| `protected static bool $reactsToFilters = true` / `static reactsToFilters()` | false: the widget reads no filters, is told none, and a filter change of the page or the list leaves it (its key and state) alone |
| `public static function key(): string` | its key where it is listed by its class and its table's target: the class name without `Widget`, in kebab case (`LatestOrdersWidget` → `latest-orders`); overridable |
| `abstract protected function body(): View` | the content, without the card: all data work belongs here |
| `protected function headerControls(): ?View` | what sits at the end of the card's heading row (a chart's filter select); null by default. Rendered with the body, never in the placeholder or on the error card |
| `#[Reactive] public array $pageFilters` | the dashboard's filters form state, by field name (Filament's `InteractsWithPageFilters`) |
| `public ?Model $record` | the record of the edit page the widget sits on; null elsewhere |
| `#[Reactive] public array $tableFilters` | the active filters of the list or page table the widget sits on, by filter key (values only, never the query) |

`title()` and the `width` of an entry (`third`, `half`, `full`) are gone with no alias (v0.27.0): `getHeading()` and
`columnSpan` replace them.

**The card.** `render()` draws `hata::components.admin.widget-card`: heading, description, icon, the controls and
the body. The heading row is drawn when there is a heading, a description, an icon or controls; its title block only
with a heading or a description (a chart with a filter and no heading has its select at the end of the row, with no
empty title block). `placeholder()` draws the card's shape with a pulse,
the same heading and icon, while a lazy widget loads.

**Failures.** An exception in `body()` or `headerControls()` is thrown in `local` and `testing`; elsewhere it is
logged (`The widget [Class] failed: …`) and the card shows "This widget could not be loaded". A heading, a description
or a polling interval that throws is thrown in `local`/`testing`, else logged and that line left out
(`Widget::safely()`), so one widget never blanks a page whose placeholders are drawn in its own request. A mistake in
the Blade markup of the view `body()` returns is not caught: Livewire renders it inside the card, where it surfaces as
an ordinary error. Keep `mount()` empty: one bundled request carries every lazy widget of a grid, so an exception in
`mount()` fails them all.

**Authorization** (`Hata\Widgets\Concerns\AuthorizesWidget`, a `boot<Trait>` hook a subclass's own `boot()` neither
skips nor replaces): every request of a widget, its first render and each Livewire update, answers 403 when
`canView()` says no, since a Livewire request can name any component. `Hata\Widgets\WidgetVisibility` (scoped) asks
each class's `canView()` once per request and user, whoever asks (the dashboard's list, the grid, the guard); for a
user other than the signed-in one it signs that user in for the call and puts the signed-in one back.

## The grid: `Hata\Widgets\WidgetGrid`

One partial (`hata::partials.admin.widgets.grid`) draws every widget grid: the dashboard's and every header and
footer grid. `new WidgetGrid(int|array $columns, list<DashboardWidget> $widgets, array $props = [])`, `render()`.

- **Columns**: a number applies from `lg` (Filament's), or columns per breakpoint (`['md' => 2, 'xl' => 3]`), each 1
  to 12, breakpoints `sm`, `md`, `lg`, `xl`, `2xl`. Anything else throws an `InvalidArgumentException` naming the
  breakpoint or the value. Below the grid's first breakpoint it has one column (every widget takes the whole row); a
  breakpoint it does not name takes the count of the one below.
- **Spans**: an entry's `columnSpan` (null is 1; `'full'` is 12), written as `--hata-span` (one span) or
  `--hata-span-<bp>` on the cell and capped at the grid's columns (`span min(span, cols)`). A span that is not allowed
  throws, naming the widget.
- The columns are the custom properties `--hata-cols-<bp>` on the grid, read by `.hata-widget-grid` /
  `.hata-widget-cell` in `resources/css/app.css`: any count from 1 to 12 with no class list. No query.
- **Visibility**: a widget whose class says no in `canView()` is left out (its own request would answer 403). A
  component that is not a `Widget` subclass (a plain Livewire name) is drawn as given, lazily, with the props.
- **Props**: every widget mounts with `pageFilters` and `tableFilters` (empty unless given; Livewire sets a reactive
  prop its parent leaves out to null, which an `array` property cannot take) and the rest of `$props` (`record`).
- **Lazy loading**: a lazy widget mounts with `lazy.bundle` on load (`x-init`, not `x-intersect`): every lazy widget
  of the grid loads right after the page, in one bundled request, whether it is on screen or not. Its key carries a
  12-character hash of the `pageFilters` and `tableFilters` it was told: a placeholder keeps the props it was drawn
  with and Livewire hands no reactive change to a component that has not loaded, so a changed filter draws every lazy
  widget anew under a new key, with the new state (its placeholder, then one bundled load), whether the old one had
  loaded or was still loading. A widget with `$isLazy` false keeps its key and takes the change through its reactive
  props, in place. A widget with `$reactsToFilters` false is told no filters and keeps its key (Known limits).
- **A widget that hides itself in the browser** (an empty notice, a dismissed one: `data-hata-hidden` on its root)
  takes no room: its cell, a grid with no visible cell, and a header or footer area (`.hata-widget-area`) with none
  are `display: none` (four CSS rules, each one `:has()` level deep; a cell's one child is its widget's root).

## Listing widgets: `DashboardWidget` and `WidgetEntry`

`Hata\Widgets\DashboardWidget` is one cell of a dashboard: `new DashboardWidget(string $key, string $component,
string|Closure|null $permission = null, int|string|array|null $columnSpan = null, int $order = 100)`. Its
`component` is a widget class or a Livewire component name; `permission` works as for the menu items (null, a gate
ability, or a `Closure(HataUser): bool`). `DashboardWidget::make(OrdersWidget::class)` reads it from the class: the key
(`key()`), the order (`getSort()`), the span (a fresh instance's `getColumnSpan()`) and the permission (`canView()`
through `WidgetVisibility`, asked as the user the registry is read for). A class that is not a `Widget` subclass is
refused (`InvalidArgumentException`).

`Hata\Widgets\WidgetEntry` is one header or footer widget: `new WidgetEntry(string $key, string $component,
string|Closure|null $permission = null, int|string|array|null $columnSpan = null, int $order = 100, string
$position = 'header')`; `WidgetEntry::make(Class)` reads key, order and span as `DashboardWidget::make()` does but
leaves `permission` null: the class's `canView()` is asked once, by the grid. An explicit `$permission` is checked by
the registry besides. `header()` (the default) and `footer()` choose the place; `toDashboardWidget()` is the cell the
grid draws; `WidgetEntry::POSITIONS` is `['header', 'footer']`.

Both registries (`DashboardWidgets`, `PageWidgetRegistry`) report, as every registry does ([admin-extensions](admin-extensions.md)),
an entry whose component Livewire cannot resolve, whose span is not allowed or (page widgets) whose position is not
`header` or `footer`: thrown in `local`/`testing`, else left out and logged.

## The dashboard: `Hata\Pages\Dashboard`

The dashboard is a Hata page (Filament's `Dashboard`): the shared page header (title "Dashboard", the greeting as its
line, the width toggle), a filters bar when `filtersForm()` has fields, and its widgets in one grid, each told the
filters as `$pageFilters`; the empty state ("Nothing to show yet") when the user sees none, or when every widget it drew
hides itself in the browser (`.hata-widget-empty`, shown by CSS after a grid with no visible cell). View
`hata::admin.dashboard`. The old `Route::view` and `resources/views/dashboard.blade.php` are gone.

| Member | Meaning |
|---|---|
| `KEY = 'dashboard'`, `key()` | the key of the dashboard served at each panel's root |
| `permission()` | null for the panel's dashboard (every user of the panel); a second dashboard's `<key>.view` |
| `title()`, `getSubheading()` | "Dashboard" and the greeting on the panel's dashboard; a second one is named as a page is (`hata_pages.<key>.label`), with no line |
| `navigationIcon()` | `home` |
| `getWidgets(): list<class-string<Widget>\|DashboardWidget>` | the widgets, in order: by default the current panel's registry (`Hata::dashboard()`, a panel's `widgets()`) for the signed-in user (`for($user)`), `[]` for a guest. A subclass returns its own classes or entries |
| `getColumns(): int\|array` | `['md' => 2, 'xl' => 3]` |
| `filtersForm(): array` | the filters form's fields; `[]` (the default) draws no filters bar |
| `protected bool $persistsFiltersInSession = true` | keep the filters in the session |
| `visibleWidgets(): list<DashboardWidget>` | `getWidgets()` as entries (a class through `DashboardWidget::make()`), each entry's permission asked (code, no query) |
| `widgetGrid(): WidgetGrid` | the grid of the visible widgets with `['pageFilters' => $this->filters]` |

**Served per panel.** `PanelRoutes` serves at each panel's root (`/admin`, `admin.dashboard`; `/<path>`,
`<id>.dashboard`) the class `Pages::dashboardFor($panelId)` names, as a full-page Livewire route with its
`routeMiddleware()`; there is no `/admin/dashboard`. `getWidgets()` reads the current panel's registry, so one class
serves every panel with each panel's widgets.

**Replacing a panel's dashboard.** A subclass that keeps the key `dashboard`, listed among that panel's pages
(`config/hata.php` → `pages` for the admin, a panel's `pages()`), becomes that panel's dashboard; one panel's dashboard
never touches another's. Dashboards are not entries of the pages registry: `Hata::pages()->find('dashboard')` is null;
ask `Pages::dashboardFor($panelId)` (the panel's class, else `Hata\Pages\Dashboard`). `Pages::add()` refuses, with an
`InvalidArgumentException` naming the class and the reason:

- a page keyed `dashboard` that is not a `Dashboard` subclass;
- a replacement whose `permission()` or `cluster()` is not null (a panel's dashboard opens to every user of the panel
  at its root);
- the same class added twice for one panel, or a second, different class for a panel that has one;
- any `Dashboard` subclass, of any key, whose `table()` or `filters()` is not empty: its `$filters` hold its filters
  form's state (show a table in a widget);
- `Hata::pages()->remove('dashboard')` and `modify('dashboard')`: a panel always has a dashboard; replace it, or remove
  its widgets (`Hata::dashboard()->remove()`).

**A second dashboard** is a `Dashboard` subclass with a key of its own: a Hata page like any other
(`admin.pages.<key>`, its menu item, its permission `<key>.view`, its label `hata_pages.<key>.label`), drawing the
widgets its `getWidgets()` gives (the panel's registry unless it overrides it), and, unlike the panel's dashboard,
header and footer widgets (`getHeaderWidgets()`, `Hata::widgets('pages.<key>')`).

**Header and footer widgets on the panel's dashboard** are refused: `Hata::widgets('pages.dashboard')` throws ("a
dashboard is widgets in one grid of its own: add yours with Hata::dashboard(), or the dashboard's getWidgets().").

### Filters: `Hata\Pages\Concerns\HasFiltersForm`

Filament's `HasFiltersForm`: a second form of the page on the shared form core ([forms](forms.md)), its fields from
`filtersForm()`, its state in `public array $filters` (state path `filters`, `Form::statePath()`), labelled as a page's
form is (`hata_pages.<key>.fields.<name>`), drawn in a bar of up to four columns above the grid.

- **Every value field is made `live()`**, so a change re-renders the page and its widgets: a non-lazy widget gets the
  new `$pageFilters` through `#[Reactive]`; a lazy one is drawn anew under a new key (the grid, above).
- **Kept in the session** (`$persistsFiltersInSession`) per panel and dashboard under
  `hata.dashboard.<panel>.<key>.filters` (`filtersSessionKey()`), written on each change, read on mount. Nested
  field names (`range.from`) are kept by their dotted names.
- **Invalid values are dropped**: on mount and on every change the state is checked against the form's rules, and a
  field that fails (an option removed in code since it was kept, a value forged in a request) goes back to its
  default, never shown as an error nor passed to the widgets.
- **`FormPlace::DashboardFilters`** refuses, naming the field and the fix: media (`MediaFile`, `Gallery`), rows
  (`Repeater`, `Builder`, `MenuItems`), links (`Link`), rich text, `translatable()`, `aside()`, `visibleJs()`/
  `hiddenJs()`, `afterStateUpdatedJs()` and every state hook but `live()`; the rest follows the page form's rules.
  Use a `Select`, a `DatePicker`, a `TextInput`, a `CheckboxList`.
- `getFiltersForm()` (built once per request), `hasFiltersForm()`, `filtersSessionKey()`; the hooks
  `mountHasFiltersForm()` and `updatedHasFiltersForm()` are trait hooks the browser cannot call.
- The name `$filters` is the page table's filter state on other pages; a dashboard has no table, which is why one that
  declares `table()` or `filters()` is refused.

```php
use Hata\Forms\Components\Select;
use Hata\Pages\Dashboard;

class SalesDashboard extends Dashboard   // a second dashboard: /admin/sales, permission sales.view
{
    public function key(): string
    {
        return 'sales';
    }

    public function getWidgets(): array
    {
        return [RevenueStatsWidget::class, RevenueChartWidget::class, LatestOrdersWidget::class];
    }

    public function filtersForm(): array
    {
        return [
            Select::make('period')->options(['7d' => 'Last 7 days', '30d' => 'Last 30 days'])->default('7d'),
        ];
    }
}

// in a widget: $this->pageFilters['period'] ?? '7d'
```

## `StatsOverviewWidget` and `Stat`

`Hata\Widgets\StatsOverviewWidget` (abstract): a tile per `Stat`, no card heading by default (set `$heading` for one).

- `abstract protected function getStats(): array` (list of `Stat`): the widget's queries go here; keep them constant
  (one grouped query, never one per stat). Called once per render (`getCachedStats()`), however often it is read.
- `protected function getColumns(): int`: tiles per row on a wide card, by default as many as the stats up to 3, 4 for
  four, 3 for more; a site's value is clamped to 1–6. The tiles follow the card's width, not the window's (container
  queries: 2 from `@md`; 3 at `@3xl`, 4 at `@4xl`, 5 at `@5xl`, 6 at `@6xl`), so a stats widget in a narrow cell does not cram them.
- No stats: the line "No records yet".

`Hata\Widgets\StatsOverviewWidget\Stat`, Filament's names:

| Method | Meaning |
|---|---|
| `Stat::make(string $label, string\|int\|float\|Htmlable $value)` | the label (printed as given, escaped) and the value (an `Htmlable` printed as markup) |
| `description(?string)` | a line under the value, escaped |
| `descriptionIcon(?string $icon, string $position = 'after')` | a Flux icon `before` or `after` the description; another position throws |
| `descriptionColor(?string)`, `color(?string)`, `chartColor(?string)` | the description's colour, the stat's (description and sparkline), the sparkline's; each one of `WidgetColor::NAMES`: `primary` (the panel's accent), `success`, `danger`, `warning`, `info`, `gray`. Another throws an `InvalidArgumentException` naming it, when it is set |
| `icon(?string)` | a Flux icon by the label |
| `chart(?array $points)` | the sparkline's points in order (keys ignored) |
| `url(?string $url, bool $shouldOpenInNewTab = false)` | the tile is a link: `wire:navigate` in the tab, or `target="_blank" rel="noopener"` |
| `extraAttributes(array)` | attributes of the tile's element, merged over the defaults (its own win, `data-test="stat"` and the link's are the defaults); string and `Stringable` values are escaped with `e()`, so a value taken from a record cannot leave its attribute; an `Htmlable` value is the site's markup and goes in as it is |

Defaults: the description in gray, the sparkline in gray (Filament's): `chartColor()`, then `color()`, win. The colour
classes are written out once, in `Hata\Widgets\WidgetColor` (`text()`, `graphic()`), so Tailwind finds them.

**The sparkline is drawn by the server** (`Hata\Widgets\Sparkline::path(array $points, int $width = 100, int $height =
24): ?string`): an SVG polyline with a 10% fill under it, the points spread over the width, lowest at the bottom.
Points that are not finite (`INF`, `NAN`) are dropped; fewer than two left draw nothing; equal points are a flat line
at mid height (no division by zero); coordinates rounded to 2 decimals. No script, no chart chunk.

## `ChartWidget`

`Hata\Widgets\ChartWidget` (abstract), Filament's names, drawn by Chart.js 4.5.1:

| Member | Meaning |
|---|---|
| `abstract protected function getType(): string` | one of `ChartWidget::TYPES`: `line`, `bar`, `pie`, `doughnut`, `polarArea`, `radar`, `scatter`, `bubble`; another throws an `InvalidArgumentException` naming it |
| `abstract protected function getData(): array` | Chart.js data: `labels` and `datasets` |
| `protected function getOptions(): array\|RawJs\|null` | Chart.js options; Hata fills in only what they leave out (below). `RawJs` for options with functions |
| `protected function getFilters(): ?array` | value => label; a select at the end of the card's heading (`headerControls()`), `wire:model.live` on `$filter`. Called once per render |
| `public ?string $filter` | the chosen filter; null, or a value not offered (a forged request), becomes the first key before `getData()` runs, so the select and the data agree |
| `protected ?string $maxHeight` | the canvas's CSS `max-height` (`'300px'`); null for none |
| `protected ?string $color` | the colour of the datasets that set none, one of `WidgetColor::NAMES` (checked); null for the series palette |

`Hata\Support\RawJs::make(string $js)` (Filament's name, an `Htmlable`) is JavaScript written out unquoted where the
config goes to the browser: a tick formatter (`'callback' => RawJs::make('(value) => value + " ₴"')`). It is the site's
own code, never a visitor's text. `RawJs::encode()` writes the config as JSON with each `RawJs`, at any depth, in its
place (through a random marker per call); `RawJs::isIn()` tells whether there is one.

**In the browser.** The partial puts the config (`{type, data, options, color}`) in `data-chart-config`; the Alpine
component `hataChart` (`resources/js/chart-widget.js`) draws it on a `wire:ignore` canvas.

- **Parsing**: `JSON.parse` unless the config holds `RawJs`; only then the partial adds `data-chart-js` and the
  config is evaluated with `new Function`. A page under a CSP that forbids `unsafe-eval` (Livewire's CSP-safe build)
  draws every chart without `RawJs` and fails only those with it, as Filament's raw JS would.
- **Updates in place**: a Livewire update of the widget (its filter, a poll, the dashboard's filters) changes the
  attribute; a `MutationObserver` gives the chart the new data and options (`chart.update()`), never a new canvas;
  the chart is recreated only when its type changed.
- **Colours**: datasets without colours take `$color`, else the series palette: the panel's accent first, then the
  twelve colours `--hata-chart-series-1` … `-12` less the one nearest the accent (twelve distinct colours; 500/600
  shades in light, 400 in dark), each point of a pie, doughnut or polar area chart its own (border the card's surface).
  Named colours are `--hata-chart-{primary,success,danger,warning,info,gray}`; text, grid lines and font
  (`--hata-chart-text`, `-grid`, `-surface`) follow light and dark, and the chart redraws when `.dark` changes on
  `<html>`. Colours are read through a 1×1 canvas, so any CSS colour (oklch) works.
- **Category labels stay level**: on a horizontal category axis (the x axis unless `indexAxis: 'y'`, and any
  horizontal `category` scale; not on pie, doughnut, polar area, radar, scatter or bubble charts) Hata sets
  `ticks.maxRotation: 0`, `autoSkip: true`, `autoSkipPadding: 12` where the options leave them out: labels that do not
  fit are skipped, not turned 45°.
- **Reduced motion**: `animation: false` when the system asks for `prefers-reduced-motion` (unless the options set it).
- **Errors**: a draw that throws (a broken `RawJs`) is reported with `console.error('Hata: the chart could not be
  drawn.', …)` and tried again after the widget's next Livewire update, even with the same config.
- **The chunk**: Chart.js (`chart.js/auto`) is `resources/js/chart.js`, a chunk of its own (about 202 kB, 69 kB
  gzipped) imported when the first chart of the page starts; a failed import is forgotten so the next chart tries
  again. A page without a chart never requests it (asserted in the browser suite); the admin's main script grew by
  about 2 kB.

## `TableWidget`

`Hata\Widgets\TableWidget` (abstract; Filament's `TableWidget`) declares its table as a Hata page does (decision 90)
and runs on the shared table code (`HandlesRecordTable`, `HasListExtensions`, `InteractsWithTable`, `TableView`):

| Member | Meaning |
|---|---|
| `public static string $model` | the model whose records it shows; with `records()`, unset (a plain `Hata\Tables\Record`) or a `Record` subclass |
| `abstract public function table(): array` | its columns (`TextColumn::make('name')`, …), or a list column itself (`TableColumn`) for what a declaration does not say (`visibleIn`, `align`) |
| `getEloquentQuery(): Builder` | the base query (the model's): add scopes, eager loads and, with `perPage()` false, a `limit()`. Narrowed by the current panel (`Panel::scopeRecordQuery()`, the widget as owner) |
| `records(): array\|Collection\|null` | rows by key, each its attributes, instead of a query (null: the query) |
| `defaultSort(): ?array` | `[key, 'desc']` by default; null with `records()` (the array's order) |
| `recordActions(): array` | actions on one record (`Hata\Actions\Action`), as on a page's table |
| `perPage(): int\|false` | 5; `false` shows every record of the query in one query, with no count and no pagination bar |
| `getRecordUrl(Model $record): ?string` | the first column's link, which a click on the row follows too; called per row, so no query |
| `emptyStateHeading()`, `emptyStateDescription()`, `emptyStateIcon()` | the empty state; null for Hata's "Nothing to show" and an inbox |
| `static target(): string` (final) | `widgets.<key>` |
| `protected int\|string\|array $columnSpan = 'full'` | the whole row by default |

- **No search, no filters bar, no bulk actions** (no checkboxes): a filter or bulk action a module aims at the widget's
  target is not drawn and narrows nothing.
- **Labels**: a column or action without `label()` is named by its name, as Filament does (`created_at` → "Created
  At"); give `label()` (a translation key or text) for anything shown to a client.
- **Sort and page** stay in the widget's state (`$tableSortColumn`, `$tableSortDirection`, Filament's names), out of
  the page's address; the table always opens on its first page (`StartsOnFirstPage`), whatever `?page=` the host page
  has.
- **Sorting an unpaged table** (`perPage()` false): the query reads its rows in its own order (so its `limit()` keeps
  the same records), and a sort chosen in the header re-orders those rows in PHP, never reads other rows: by the
  record's attribute of the column's name, else the value the column shows (enums by value or name, dates by time,
  markup by its text, `''` as null), numbers numerically, strings by `Collator` in the app's locale (without ext-intl:
  case-insensitively, with Ukrainian and Russian letters in alphabet order), nulls last, ties by key.
- **Record actions** run on the action runner ([admin-extensions](admin-extensions.md), "Actions"): the widget's
  `canView()` is asked again (403), the action must be one of the widget's own or a module's under `widgets.<key>`
  (else 404) and shown to the user (else 403), the record must be in the panel-scoped `getEloquentQuery()` (a forged key outside it is
  the "record is gone" toast and nothing runs), and the action must allow it (403); a closure runs with `$this` the
  live widget.
- **Extending**: its columns are compiled from `table()` once per instance and read through the list registries as
  the widget's own entries; its record actions are compiled from `recordActions()` per request by
  `ActionList::compile()` (code, no query, so their closures see the live widget's `$record` and filters). A module
  adds, changes or removes them with `Hata::columns('widgets.<key>')`, `Hata::recordActions('widgets.<key>')` and
  `Hata::toolbarActions('widgets.<key>')` (a same-name `add()` replaces). Only these registries read
  `widgets.<key>`; every other registry refuses it ("… a table widget reads only its columns, record actions and
  toolbar actions."). `hata:admin` lists only what was registered for a `widgets.<key>` target, not the widget's own
  columns.
- **Cost**: the query's page and its count (no count with `perPage()` false), plus one query per eager load, whatever
  the number of rows (asserted equal for 1 and 20 rows).
- A widget with no columns, or with neither `$model` nor `records()`, throws a `LogicException` naming it; a
  `records()` widget whose `$model` is not a `Record` subclass too.

## `NoticeWidget`

`Hata\Widgets\NoticeWidget` (abstract; Hata's own, Filament has none): a notice as Flux's callout, light and dark,
never in a card.

| Member | Meaning |
|---|---|
| `protected ?string $heading` / `getHeading()` | as any widget's |
| `protected ?string $message` / `getMessage(): string\|Htmlable` | a translation key or text; a string is escaped, an `Htmlable` printed as markup. Null or `''` (after trimming) draws nothing |
| `protected string $color = 'info'` / `getColor()` | `NoticeWidget::COLORS`: `info` (Flux `sky`, `information-circle`), `success` (`green`, `check-circle`), `warning` (`amber`, `exclamation-triangle`), `danger` (`red`, `x-circle`), `gray` (`zinc`, `bell`); another throws an `InvalidArgumentException` naming it |
| `icon()` | the colour's icon; return null for none |
| `getActions(): list<Hata\Actions\Action>` | links at the end: actions with `url()` |
| `protected bool $isDismissible = false` / `isDismissible()` | a close button |
| `$isLazy = false`, `$columnSpan = 'full'` | drawn with the page (it is cheap), across the row |

Each link is a `Hata\Actions\Action` with `url()` (v0.30.0; `NoticeAction` is gone):
`Action::make('guide')->label('Read more')->url('/docs', shouldOpenInNewTab: true)->icon('book-open')`, drawn with its
label, icon and address. A same-tab link uses `wire:navigate`; a new-tab one gets `target="_blank" rel="noopener"`. An
action without an address ("… has the link [name] without an address: give it url().") or one that runs something
or opens a modal ("… has the action [name] that runs something …") is refused when the notice renders; a link the
site hides (`visible()`, `hidden()`, `authorize()`) is left out.

- **Nothing to say**: an empty message draws an empty root with `data-hata-hidden`: no callout, and in a grid no cell
  (the grid's CSS above).
- **Failures**: an exception is thrown in `local`/`testing`, else logged and nothing drawn (no error card).
- **Dismissal is the browser's**: the root carries `data-notice-key="hata.notice.<key>.<16 hex of xxh128(heading +
  message)>"`; an inline script inside the root hides it while the page is parsed when `localStorage` holds the key
  (no flash), the close button stores the key and hides it, and the Alpine component `hataNotice`
  (`resources/js/notice-widget.js`) keeps it hidden through Livewire's morphs (a dashboard filter, a poll). A changed
  heading or message is a new key, so it shows again. No query, nothing stored on the server; another browser shows it.

## Header and footer widgets on every admin screen

Every admin screen draws header widgets (under its page header) and footer widgets (after its content), Filament's
names. A screen lists its own; a module adds to any screen with `Hata::widgets($target)`.

| Screen | Its own | Target |
|---|---|---|
| a Hata page (settings pages, Maintenance, Themes, Positions, account pages, a second dashboard included) | `Page::getHeaderWidgets()`, `getFooterWidgets()`, `getHeaderWidgetsColumns()`, `getFooterWidgetsColumns()` (2) | `pages.<key>` (chain `pages.*`, `pages.<key>`) |
| a theme's settings | none | `pages.theme-settings` (the page key `theme-settings` is reserved: `Pages::OWN_TARGET_KEYS`) |
| a resource's list (users and roles included) | `Resource::getHeaderWidgets()`, `getFooterWidgets()` | `resources.<key>` (chain `resources.*`, `resources.<key>`) |
| a resource's create page | `Resource::getCreateHeaderWidgets()`, `getCreateFooterWidgets()` | `resources.<key>.create` (its own only) |
| a resource's edit page | `Resource::getRecordHeaderWidgets()`, `getRecordFooterWidgets()` | `resources.<key>.record` (its own only) |
| a content type's list, create and edit page (blocks too) | the same `Resource` methods (a content type is a resource) | `content.<type>`, `content.<type>.create`, `content.<type>.record`; lists chain `content.*`, the group (`content.@records`, `@taxonomies`, `@blocks`), `content.<type>` |
| All blocks | | `content.@blocks` |

A resource's three pages share `getHeaderWidgetsColumns()` and `getFooterWidgetsColumns()` (2). The `.create` and
`.record` targets inherit nothing: neither the list's target nor a wildcard applies to them. Not drawn: the panel's
dashboard (its own grid, above) and the media library (admin/media, the batch page) until it moves to the shared API
(roadmap item 8).

**What a widget is told**: on a list or a page with a table, `tableFilters` (the active filter values, read only when
a widget is drawn); on an edit page, `record` (the model); on a create page, nothing (there is no record yet). The
own lists hold classes (`WidgetEntry::make()` reads them) or entries; the same key twice on one screen (the same class
in header and footer) is a registration mistake ("… listed twice on [target] under the key [key]: list it once, or
give the second a key of its own (new WidgetEntry(...))."): thrown in `local`/`testing`, else logged and the second
skipped. A screen's own widgets come first in the registry's resolve, so a module's `modify()` and `remove()` reach
them by key and a same-key `add()` replaces one.

**Where they are drawn** (the seam, `Hata\Widgets\HasPageWidgets` with the trait `Concerns\DrawsPageWidgets`):
`Page`, `ResourceListPage`, `ResourceFormPage` and `ThemeSettingsPage` implement it with one method,
`protected function widgetGrids(): array` (`[?WidgetGrid $header, ?WidgetGrid $footer]`, through
`PageWidgets::grids()`), asked once per render and each grid drawn once. A screen's view never draws them itself:

1. the shared page header (`<x-hata::admin.page-header>`) draws the header grid right under itself;
2. the central area (`<x-hata::admin.content>`) draws the header grid at the top of its slot when no page header did,
   and the footer grid at its end (each in a `hata-widget-area` wrapper, `data-test="header-widgets"` /
   `"footer-widgets"`);
3. `Hata\Widgets\PageWidgetsFallback`, a Livewire `render` listener, puts the grids not drawn yet into a bare view's
   root element (after its opening tag, before its own closing tag; wrappers `mb-6` / `mt-6`), so a page with a view
   of its own gets its widgets with no call. Limits: the view must have one root element that is closed (tags inside
   comments, scripts and styles are not counted); a view whose markup has no such root gets no fallback grids.

On an edit page the page header and the header widgets sit before the record's `<form>` (Save is `type="submit"
form="record-form"`), and the footer widgets after it, so a widget's own inputs never submit the record. Maintenance
and theme settings use the shared page header since v0.27.0. A screen with no widget of its own and none registered
skips the registry: no grid, no markup, the same queries as before (asserted per screen, 27 of them).

## `Hata::widgets()`

`Hata::widgets(string|array $targets): TargetScope` is a targeted registry (decision 83's shape, `PageWidgets`, name
"page widget"); its `TargetScope` has `add()`, `addLazy()`, `remove()` and `modify()` (no `has()` or `find()`: what a
target resolves is listed by `hata:admin`):

```php
use Hata\Hata;
use Hata\Widgets\WidgetEntry;

Hata::widgets('resources.users')->add(WidgetEntry::make(\App\Hata\Widgets\SignupsWidget::class));
Hata::widgets('pages.site-settings')->add(WidgetEntry::make(\App\Hata\Widgets\SetupNoticeWidget::class)->footer());
Hata::widgets('content.posts.record')->add(WidgetEntry::make(\App\Hata\Widgets\PostTrafficWidget::class));
Hata::widgets('resources.equipment')->remove('stock');   // a widget the resource lists itself
```

Valid targets: `content.*`, `content.@records`, `content.@taxonomies`, `content.@blocks`, `content.<type>`,
`content.<type>.create`, `content.<type>.record`, `resources.*`, `resources.<key>`, `resources.<key>.create`,
`resources.<key>.record`, `pages.*`, `pages.<key>`, `pages.theme-settings`. Refused with the list: `profile`,
`register`, `widgets.<key>` (a table widget's table, not a screen) and `pages.dashboard` (above).

`php artisan hata:admin` prints one "Page widgets [<target>]" table per target that received a call (position,
component, column span). A class-made entry (`WidgetEntry::make()`) shows the permission "everyone": its `canView()`
is asked by the grid, not by the registry. A screen's own widgets are not in the registry until the screen asks, so
they are not listed.

## The dashboard registry: `Hata::dashboard()`

`Hata::dashboard()` (`Hata\Support\Admin\DashboardWidgets`, the admin panel's; another panel's is
`Hata::panel('<id>')->dashboard()` or its `widgets([...])`) holds the panel dashboard's widgets: `add()` takes an
entry or a class (`DashboardWidget::make()` reads it), `remove()`, `modify()`, `for($user)`.

```php
Hata::dashboard()->add(\App\Hata\Widgets\OrdersWidget::class);
Hata::dashboard()->add(new DashboardWidget('orders', \App\Hata\Widgets\OrdersWidget::class, 'orders.view', ['md' => 2, 'xl' => 1], 30));
Hata::dashboard()->remove('recent-changes');
```

Hata's own (admin panel only):

| Key | Order | Span | Kind | What |
|---|---|---|---|---|
| `content` | 10 | full | `StatsOverviewWidget` (`ContentWidget`) | a stat per active routable type the user may list: label, total, the type's icon, "N published · M drafts" (in the warning colour with drafts) or "Always published" for a type without publication, a link to the list. One grouped query on `entries`; "published" counts the stored status, so a scheduled record counts as published |
| `recent-changes` | 20 | full | `TableWidget` (`RecentChangesWidget`) | the 8 records last edited (`LIMIT`) among the types the user may list: title with the type's icon, type (from `md`), language (from `lg`, only with several active content languages), status badge, edited time; each row links to its edit page; `perPage(false)`. One query on `entries` |

`recent-changes` is shown to a user who may list at least one active content type (a block type included), `content`
to one who may list at least one active routable type; their `canView()` mirrors the same checks, so their own
requests are guarded too. Their Livewire names, `hata::admin.widgets.content` and `…recent-changes`, resolve through
`Livewire::resolveMissingComponent`.

## Security

- **Each widget request re-checks `canView()`** (403, `AuthorizesWidget`), and a table widget's row action asks it
  again. A widget that loads sensitive data decides in `canView()`, never only in the registry entry that lists it.
- **An entry's own `permission` is not re-checked on the widget's requests.** A `DashboardWidget` or `WidgetEntry`
  built with the constructor and a `permission` stricter than the class's `canView()` hides the widget from the
  listing, but a forged Livewire request to the component passes the guard if `canView()` lets it. Put the check in
  `canView()` (Hata's own widgets mirror their entries' checks there). `make()` builds the permission from
  `canView()` (dashboard) or leaves it to the grid (page widgets), so a class-made entry has no such gap.
- A table widget's records are those of its panel-scoped `getEloquentQuery()`; a forged record key outside it runs
  nothing. A panel's `modifyRecordQueryUsing()` narrows the table and its row actions too (an empty table, a refused
  action).
- **The browser calls only a widget's actions.** Every public method of the widget bases (`Widget`, `TableWidget`,
  `ChartWidget`, `StatsOverviewWidget`, `NoticeWidget`) and their traits is refused to a Livewire call
  (`MethodNotFoundException`) unless it is one the views call (a table's `sortBy`, pagination, the action runner's `mountAction`,
  `callMountedAction`, `unmountAction`, `mountedActionStep`), even where a widget overrides it: `$wire.records()` or
  `$wire.getTableRecords()` cannot hand the browser attributes no column shows. The same rule as a page's
  (`Hata\Pages\BrowserCalls`, [hata-pages](hata-pages.md), "Browser calls"); a widget's own public methods are
  Livewire's to allow, so keep a helper that returns data `protected`. A chart's `$filter` is a property, set as usual.
- **`$record` on an edit page's widget** is the page's record, handed down when the grid draws it and re-read by its key
  on each of the widget's requests (Livewire's model synthesizer, `newQueryForRestoration()`), without the resource's
  `recordQuery()` or the panel's scope. The key is in the signed snapshot, so only a user who was shown the widget with
  that record can replay it, and `canView()` runs again; a widget that must not outlive a lost access checks it in
  `canView()` or its `body()`. To revisit with tenancy.
- A string in a stat's attributes, a stat's label and description, a notice's string message and a chart's options
  are escaped (attribute values with `e()`, text by Blade, the chart's config by the attribute); `Htmlable` values and
  `RawJs` are the site's own markup and code, printed as given.

## Cost per request

- **The dashboard's own request**: the widgets are listed from code and their permissions (`canView()` once per class),
  the filters form is built (code) and checked against its rules (on mount and on each change of a filter); no query
  of Hata's (asserted: `GET /admin` runs only the authentication middleware's two queries). Every lazy widget then
  loads in **one** bundled request; non-lazy widgets render in the page's request.
- **A screen without widgets**: unchanged; the registry is skipped when the screen lists none and nothing is
  registered (asserted per screen: same query count, no grid markup). With widgets: code to resolve the entries, the
  list's active filter values (no query), and each widget's own cost.
- **A widget**: its `body()`'s queries. `StatsOverviewWidget`: `getStats()` once per render. `ChartWidget`:
  `getFilters()` and `getData()` once per render; Chart.js loads once per page, only on a page that draws a chart.
  `TableWidget`: a page and its count (no count with `perPage(false)`) plus one per eager load. `NoticeWidget`: none,
  no request of its own (not lazy). Hata's `content` and `recent-changes`: one query each.
- **Polling**: none unless `$pollingInterval` is set; then one request per widget per interval while the tab is
  visible.
- **A filter change on a dashboard or a list**: one Livewire request for the page (non-lazy widgets that read the
  filters re-render in it) and one bundled request for the lazy widgets that read them, re-mounted with the new state;
  none for a widget with `$reactsToFilters` false.

## The generator: `hata:widget`

`php artisan hata:widget Name [--stats|--chart|--table|--notice] [--resource=key]` (`Hata\Console\Commands\MakeWidget`;
replaces `hata:dashboard-widget`, no alias).

- The name is made StudlyCase and a trailing `Widget` dropped; it must then be letters and digits starting with a
  capital (`Orders`, `RecentOrders`), else it fails.
- Writes `app/Hata/Widgets/<Name>Widget.php` (`App\Hata\Widgets`): with no flag a plain `Widget` with
  `protected ?string $heading` and `body()` returning `view('hata.widgets.<kebab>')`, plus that view in
  `resources/views/hata/widgets/<kebab>.blade.php`; `--stats` a `StatsOverviewWidget` with one `Stat`, full width;
  `--chart` a line `ChartWidget` with five labels; `--table` a `TableWidget` of the site's user model
  (`Hata::userModel()`) with `name` and `created_at` (sortable, date), newest first, full width; `--notice` a
  dismissible `NoticeWidget` in `info`. Each writes a class that renders as written.
- Never over an existing file: the class or the view already there fails with "… already exists. Nothing was
  changed."; two kinds together fail ("Choose one kind: …").
- It never edits the provider or the resource; it prints the line to add. Without `--resource`:
  `Hata::dashboard()->add(\App\Hata\Widgets\<Name>Widget::class);` for `HataProvider::boot()`. With
  `--resource=<key>` (a resource's or a content type's key; an unknown key fails before anything is written): the
  line `return [\App\Hata\Widgets\<Name>Widget::class];` for the resource's `getHeaderWidgets()`, and the provider
  line `Hata::widgets('<the resource's target()>')->add(\Hata\Widgets\WidgetEntry::make(…));` (`resources.<key>`,
  or `content.<type>` for a content type).

## Your own classes in the admin

**Why.** Hata's admin CSS is built once, in Hata (`dist/`), from Hata's own views: Tailwind writes only the classes it
finds there. A widget view, a page view or a column view in the site uses classes Hata's build may lack (`grid-cols-5`,
`aspect-video`), which then do nothing. A naive site build of a full Tailwind entry cannot fix it: it would emit a
second preflight and theme, and its utilities, printed after Hata's, would reorder Hata's own (a site's `hidden` or
`flex` after Hata's responsive `md:flex` breaks the sidebar and the grids).

**The recipe** (`stubs/admin-css.stub`, written by `hata:install` to `resources/css/admin.css`):

```css
@import 'tailwindcss/theme' theme(reference);
@import '../../vendor/sliusardev/hata/resources/theme-tokens.css' theme(reference);
@import 'tailwindcss/utilities' layer(components) source(none);

@source '../../app/Hata';
@source '../views/hata';
@source '../views/vendor/hata';

@custom-variant dark (&:where(.dark, .dark *));
```

- Tailwind's theme and Hata's tokens are **references**: the site's classes know Tailwind's palette and Hata's tokens
  (`bg-accent`, `text-accent-content`, `border-sidebar-border`, `dark:bg-sidebar`; Hata's values as fallbacks) and
  emit no theme CSS and no preflight.
- `resources/theme-tokens.css` holds only Hata's `@theme` (font, the neutral palette, accent and sidebar colours),
  imported by Hata's own `theme.css` too. It sits outside `resources/css`, which the package archive leaves out
  (`.gitattributes`), so a site installed from Packagist has it.
- The utilities sit in the `components` layer, below Hata's `utilities`: they never reorder Hata's classes. The
  price: on one element a site class and a conflicting Hata utility (`hidden` with a site `md:flex`), Hata's wins;
  keep the site's classes on the site's own elements.
- `source(none)` and the three `@source` lines scan only the site's admin code: `app/Hata/**`,
  `resources/views/hata/**` and the site's overrides of Hata's views (`resources/views/vendor/hata/**`). Admin code
  elsewhere needs a `@source` line of its own.
- The dark variant is Hata's (a `.dark` class on `<html>`), not the system's.

**What `hata:install` does** (each step idempotent, reported as "Admin CSS", "Admin CSS in Vite", "Admin CSS in the
Hata provider"; `Hata\Support\Install\HostFiles`):

1. Writes `resources/css/admin.css` from the stub when it is missing; an existing file is never overwritten.
2. Adds `'resources/css/admin.css'` to the `input` list of the one `laravel({ input: [...] })` call in
   `vite.config.js`, in the list's quotes and layout (one line, or one per line, with or without a trailing comma);
   already there (outside comments) is left alone. A config it cannot read safely (no or several `laravel(`, the
   input from a variable, a single string, a spread entry) is left untouched and the entry is printed under "do by
   hand".
3. The provider written from the stub starts `boot()` with
   `Hata::assets()->add('build', ['resources/css/admin.css']);`. A provider of the site's own is never edited: when it
   lacks the line (matched with any build directory, other entries and line breaks, outside comments), the line is
   printed.

Then `npm run build` (or `npm run dev` while working) builds it into `public/build`, and the admin's `<head>` prints it
after Hata's own tags. **Until it is built** the admin still answers: `AdminAssets::tags()` draws the registered
entries in one call and, only when that throws (no manifest, an entry missing from it), each entry on its own, leaving
out a missing one with a log warning (once an hour per entry, through the cache; when the cache is down, each time)
and, with `app.debug`, an HTML comment naming it. No cost on the happy path. While unbuilt: a missing manifest is seen
with one `is_file()` and Vite is not asked; an entry missing from a manifest costs Vite's two exceptions; and the
hourly check is one `Cache::add` per missing entry and request (a query on the database store), asked once per build
state in the singleton's life (a manifest rebuilt is asked again). `Hata::assets()->add(string
$buildDirectory, array $entries, ?string $hotFile = null, ?string $manifestFilename = null)` is unchanged; with no
hot file it follows Laravel's default `public/hot`, which is right for the site's own `build` entry.

**Per panel** (v0.32.0): `hata:panel` writes the same recipe for a new panel to `resources/css/panels/<id>.css`
(`stubs/panel-css.stub`, its paths from that folder), adds it to Vite with the same edit (`HostFiles::addViteInput()`,
which the admin's step 2 now calls too) and registers it with the panel's `viteTheme()` instead of `Hata::assets()`
([panels](panels.md), "A panel's own look"). Its classes and its own look apply on that panel only.

## Known limits

- One dashboard class serves every panel unless a panel lists its own replacement; a panel cannot serve a second
  dashboard under the key `dashboard`.
- A lazy widget is re-mounted (its skeleton shows) on every filter change of the dashboard or of the list it sits on,
  and so loses its own state (a chart's `$filter`, a table widget's sort and page); a non-lazy one updates in place. A
  widget that reads no filters sets `protected static bool $reactsToFilters = false`: it is told none (empty
  `$pageFilters` and `$tableFilters`) and keeps its key, so a filter change neither re-mounts nor re-renders it and costs
  it no request. Hata's `content`, `recent-changes` and every `NoticeWidget` do (a notice of a site's that reads `$pageFilters` sets
  it back to `true`).
- `Widget::icon()` is not guarded: keep it a constant.
- A page with a bare view gets fallback grids only when its markup has one closed root element.
- The media library draws no header or footer widgets until it moves to the shared API (item 8).
- A table widget has no search, filters bar or bulk actions (additive later).
- `AdminAssets` with no hot file follows `public/hot`, so while the site's `npm run dev` runs a module's prebuilt
  entries would be asked of the site's dev server too (pre-existing; to revisit with modules).

## Tests

`tests/Feature/Widgets/`: `DashboardWidgetsTest` (the base, entries, grid variables, polling, failures, 403),
`DashboardPageTest` (the page at the root with no query, replacement and its refusals, a second dashboard, filters
passed and kept, invalid kept values dropped, nested names), `StatsOverviewWidgetTest`, `ChartWidgetTest`,
`TableWidgetTest`, `NoticeWidgetTest`, `WidgetCallsTest` (the browser refused every widget base's API, its actions
allowed), `PageWidgetsTest` (lists, edit pages, pages, `Hata::widgets()`, refusals, no
widgets = no cost), `WidgetsEverywhereTest` (27 screens, the fallback), `HataWidgetsTest` (`content`,
`recent-changes`), `MakeWidgetTest`; `tests/Unit/Widgets/SparklineTest.php`; `tests/Panels/PanelDashboardTest.php`
(per-panel dashboards); `tests/Feature/Install/InstallCommandTest.php`, `HostFilesTest` and `AssetsTest` (the admin
CSS steps, an unbuilt entry); `tests/Browser/ChartWidgetTest.php` (a bitmap is drawn, a filter redraws the same canvas,
a stats page never requests the chunk, a broken config is reported), `DashboardFiltersTest.php` (a filter change
before and after the lazy widgets load), `NoticeWidgetTest.php` (dismissal, no flash on the next visit, the empty
state after the last notice is dismissed, the footer area collapses). Fixtures in `tests/fixtures/{Widgets,Pages}`.
