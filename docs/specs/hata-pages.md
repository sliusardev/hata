# Hata pages

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec stands for it. Route names stay `admin.*`.

A **Hata page** is a page of the admin that is not a model's list and form: a report, a tool, a screen of numbers.
It is a site's or a module's full-page Livewire component that extends `Hata\Pages\Page`. Hata gives it a route, a
menu item and a permission, and draws its header and table with the same markup as a resource's list, and its form,
when it declares one, with the same markup and behaviour as a resource's form (decision 96). Not to be
confused with the content type Pages (the site's public pages, [content](content.md)). The reasons are decision 90
in `docs/decisions.md`; resources are in [resources](resources.md).

## Writing a page

```bash
php artisan hata:page Reports
php artisan hata:permissions-sync
```

The command writes `app/Hata/Pages/ReportsPage.php`, lists it in `config/hata.php` → `pages` and adds its lines to
`lang/<locale>/hata_pages.php` and `hata_permissions.php` ("The generator", below). A page declared like a resource,
with a table of a model's records:

```php
namespace App\Hata\Pages;

use App\Models\QuoteRequest;
use Hata\Pages\Page;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\{DateFilter, SelectFilter};
use Illuminate\Database\Eloquent\Builder;

class QuotesReportPage extends Page
{
    public static string $model = QuoteRequest::class;

    public function navigationIcon(): string
    {
        return 'chart-bar';
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('equipment.name'),
            TextColumn::make('status')->badge(['new' => 'sky', 'done' => 'green'])
                ->labels(['new' => 'hata_pages.quotes.statuses.new', 'done' => 'hata_pages.quotes.statuses.done']),
            TextColumn::make('created_at')->date()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('status')->options(['new' => 'New', 'done' => 'Done']),
            DateFilter::make('created_at'),
        ];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('created_at', '>=', now()->subYear());
    }
}
```

Without a `render()` of its own the page draws its default view, `hata::partials.admin.page`: the shared page header
(the title, and the number of records under it) and, when `table()` has columns, the shared table with its filters,
sorting, pagination and empty state.

## `Hata\Pages\Page`

The page mirrors `Hata\Resources\Resource`: the same method names with the same meanings, so a resource's author is at
home; both use Filament's names (decision 94). Where a resource names one record (`modelLabel()`), a page has its
`title()`, Filament's page `$title`.

| Resource (`Hata\Resources\Resource`) | Page (`Hata\Pages\Page`) |
|---|---|
| `key()`: the kebab plural of `<Name>Resource` | `key()`: the kebab of `<Name>Page` (`ReportsPage` → `reports`, `SalesSummaryPage` → `sales-summary`) |
| `modelLabel()`: `hata_resources.<key>.label`; `pluralModelLabel()`: `.plural` | `title()`: `hata_pages.<key>.label`, the menu item, the header and the title |
| `navigationIcon()` = `table-cells` | `navigationIcon()` = `document-chart-bar` |
| `navigationGroup()` = `data` | `navigationGroup()` = `data` |
| `navigationSort()` = 100 | `navigationSort()` = 100 |
| `navigationParentItem()` = null | `navigationParentItem()` = null |
| none | `navigationLabel()` = `title()` (Filament's `getNavigationLabel()`): the menu item's label |
| none | `shouldRegisterNavigation()` = true (Filament's name): false leaves out the menu item; the route and permission stay |
| none | `navigationActiveRoutes(): list<string>` = []: further route name patterns on which the menu item is current |
| `permission(string $action)`: `<key>.<action>` | `permission()`: `<key>.view` by default, another ability, a `Closure(HataUser): bool`, or null for every user of the admin |
| `static string $model` | `static string $model` (only for a table of a query; with `records()`, unset or a `Hata\Tables\Record` subclass) |
| `table(): list<Column>` (`TextColumn`, `IconColumn`, …; with `contentGrid()`, `Stack`/`Split` too) | `table(): list<Column>` (none: no table; with `contentGrid()`, `Stack`/`Split` too) |
| `contentGrid()`, `cardWidth()` = null (a table) | `contentGrid()`, `cardWidth()` = null (a table; "Card grid") |
| `filters(): list<Filter>` (`SelectFilter`, …) | `filters(): list<Filter>` |
| `getEloquentQuery(): Builder` (the model's query by default) | `getEloquentQuery(): Builder` (the model's query by default) |
| none | `records(): array\|Collection\|LengthAwarePaginator\|null` (null: the query; "A table of an array") |
| `defaultSort()` = `[key, 'desc']` | `defaultSort(): ?array` = `[key, 'desc']`; with `records()`, null (the array's order) |
| `getTabs()`, `getDefaultActiveTab()`, `$automaticTabs` (built-in All, publishing tabs, Trash) | `getTabs()`, `getDefaultActiveTab()`, `$automaticTabs` (built-in All): "Tabs" |
| `perPage()` = 25 | `perPage()` = 25 |
| `maxContentWidth()`, `contentAlignment()` = null (the panel's, else the list full, aligned left) | `maxContentWidth()`, `contentAlignment()` = null (the panel's, else full, aligned left) |
| `newModel()` | `newModel()` |
| `form(): list<Field\|Section>` (a model's attributes, saved by `SaveRecord`) | `form(): list<Field\|Section>` (none: no form): the page's own form, read with `$this->form->getState()` in the page's `save()` ("A page with a form") |
| `getHeaderWidgets()`, `getFooterWidgets()`, `getHeaderWidgetsColumns()`, `getFooterWidgetsColumns()` (2) for its list; `getCreateHeaderWidgets()`/`…Footer…`, `getRecordHeaderWidgets()`/`…Footer…` for its create and edit pages | `getHeaderWidgets()`, `getFooterWidgets()`, `getHeaderWidgetsColumns()`, `getFooterWidgetsColumns()` (2): "Header and footer widgets" |
| `getPages()`, `readOnly()`, the hooks | none; `render()` for a view of its own |

A column's and a filter's label is `hata_pages.<key>.fields.<name>` unless it sets one. The columns and filters are
the resource's (`Hata\Tables\Columns\*` and `Hata\Tables\Filters\*`) with the same modifiers ([resources](resources.md), "The
list"). A page's column never takes a `Select`'s option labels from the page's form: give `labels()` or
`formatStateUsing()`, or the stored value is drawn. As a resource's are, a page's `table()` and `filters()` are
compiled into the list registries when the page registers, under the target `pages.<key>` (`Page::target()`; the
chain is `pages.*`, then `pages.<key>`), keyed by the column's or filter's name with the orders 10, 20, … in the order
the page declares them. The page's table reads them from there (the trait `HasListExtensions`, as a resource's list),
so a module adds a column between them, changes or removes one, with `Hata::columns('pages.reports')` and
`Hata::filters('pages.reports')`, or for every page's table with `pages.*` ([admin-extensions](admin-extensions.md),
"Targets"). A page drawn without being registered (a test's `Livewire::test()` of a class not in the registry) has no
columns. Record and toolbar actions on `pages.<key>` run on the page through the action runner (the record found in
`getEloquentQuery()`, the page's guard checked again, "Actions" below), with an int or a string record key.

`allows(HataUser $user)` answers whether the user may open the page: `admin.access` (unless its cluster does not
require it, see "Clusters with their own path") and the page's permission as registered (a `modify()` of its entry
applies).

**A closure permission** (decision 114; `PageEntry::$permission` is `string|Closure|null`): `permission()` may return a
`Closure(HataUser): bool`, which decides alone, with no gate, so `Gate::before` does not let a super admin through:
for a page that is not there for anyone while some condition holds. Hata's Positions page
([blocks](blocks.md), "Positions") opens while a block type is active and the user may view, edit or create one: a
gate would open it to a super admin with no block type at all. The closure is called on every check (the menu, the
cluster's tabs and redirect, `GuardsPage` on every request), so it must not query beyond what the request already
remembers. No permission is registered for it (as for another ability), and an own page's closure is locked like a
string (`modify()` may not replace it).

`routeMiddleware(): array` (Filament's name) is middleware for the page's route besides the admin's (or its cluster's)
own, such as `['password.confirm']`; `[]` by default, read once when the routes register.

## Registering

- A site lists its pages in `config/hata.php` → `pages` (a list of classes, top level, beside `resources`). They are
  added when the registry `Hata\Pages\Pages` is built, before any provider boots, after the content types (so a
  page's key is checked against theirs).
- A module adds its own with `Hata::pages()->add(ReportsPage::class)` in its provider's `boot()`.
- The registry is on the shared base ([admin-extensions](admin-extensions.md)): `remove()` and `modify()` work as for
  the other registries (a `modify()` closure runs whenever the registry is read, every `find()` and `all()`, so it
  must be pure). A removed page has no route and no menu item; its permission stays registered. Its entry is a
  `PageEntry` (`key`, `class`, `page`, `permission`, `order`, `cluster`; `route()` and `path()`).
- Unlike the other registries, a page that cannot be registered is refused **at once** with an
  `InvalidArgumentException`, since its route and permission would otherwise be half made: a class that is not a
  `Page`; a key that is not lowercase letters, digits and hyphens; a key another page has; a key that is a first
  segment of the admin's own pages (`Pages::RESERVED`: `content`, `media`, `users`, `roles`, `forms`, `form-messages`, `channels`, `outgoing-messages`, `payments`, `payment-gateways`, `redirects`, `resources`, and those of every admin route registered so far, a module's too, the routes named
  `admin.pages.*` left out; `Pages::takenSegments()`, read once per route list being built and again when it grew;
  with a cached route list, `route:cache`, only `RESERVED`, since the build that cached it already refused every
  clash and reading it would make every route anew); and a
  default permission whose group already exists (a resource's, a content type's). The route's segment is checked
  once more when the routes register.
- **Hata's own pages** (`themes`, the Themes page, [themes](themes.md); `maintenance`, the Maintenance page,
  [maintenance](maintenance.md); `media`, `media-optimize` and `media-move`, [media](media.md)) are Pages too, added by HataServiceProvider with `Pages::addOwn()` when the registry
  is built, before the config's, so a site's page cannot take their keys (it is refused as "already the page …"). A
  site or a module may `remove()` one or `modify()` its menu entry (order, …), but a `modify()` that changes its
  `permission` throws at once (`InvalidArgumentException`: "The permission of Hata's own page [themes] cannot be
  changed."), and so does an `add()` of a `PageEntry` of its class with another permission: the permission guards
  the page's routes and actions. Its key stays its own after a `remove()`, since its routes under it stay: another
  class keyed like it is refused ("its key [themes] is Hata's own page …"). The registry does not name Hata's
  pages; it keeps what `addOwn()` was given. `addOwn()` is public only because the service provider calls it: it is
  `@internal`, for Hata's own pages alone; a site's or a module's page is added with `add()` (or the config).
  An own page may hold a key in `RESERVED`, its own section's segment (`media`; `Pages::ownsSection()`), which a
  site's page is still refused, and an own page never registers a `<key>.view` permission group: Hata's own
  permissions are declared in `config/internal/permissions.php`.
- **Dashboards** (`Hata\Pages\Dashboard` subclasses, [widgets](widgets.md)): one that keeps the key `dashboard` is
  not an entry but its panel's dashboard, served at the panel's root (`Pages::dashboardFor($panelId)`;
  `find('dashboard')` is null); `remove('dashboard')`, `modify('dashboard')`, a replacement with a `permission()` or a
  `cluster()`, the same class twice for a panel, a non-`Dashboard` page keyed `dashboard` and any dashboard with
  `table()` or `filters()` are refused. A subclass with a key of its own is a page like any other (a second
  dashboard). The key `theme-settings` is reserved (`Pages::OWN_TARGET_KEYS`): it is the theme settings page's widget
  target.
- With the default `permission()` Hata registers the group `<key>` with the action `view`, labelled by the site's
  `hata_permissions.php`. Another ability is registered by its owner; null opens the page to every user of the admin.
- Its `table()` columns and `filters()` are compiled (`toTableColumn()`, `toTableFilter()`) before the page is added,
  so one that cannot be drawn (a `ViewColumn` without a view, a `SelectFilter` without options) refuses the page
  whole, and then added to `Hata::columns('pages.<key>')` and `Hata::filters('pages.<key>')`. A removed page's
  entries stay there, unread. `table()` and `filters()` are read **once, when the page registers, on the registry's
  instance**, not per request on the live page: what they return cannot depend on the page's state (its filters,
  its properties after `mount()`); a filter's options that need a query or the request stay lazy (a closure, as a
  relation filter's are), read only when the page's own table is drawn.
- A page that declares `records()` (its class overrides it) is refused, the page and the part named, when its
  `$model` is set and is not a `Hata\Tables\Record` subclass, or it has a relation filter
  (`SelectFilter::relationship()`, `SelectFilter::query()`), a `counts()` column or a related column (`maker.name`): each needs a query.
- A page with `table()` columns that sets no `$model` and declares no `records()` is refused ("declares table() but
  neither $model nor records()").

## Route, menu and permission

A page appears in the admin when registered through `config('hata.pages')` or `Hata::pages()->add()`, and in another
panel when that panel lists it (`Panel::pages()`): there at `/<path>/<key>`, named `<id>.pages.<key>`, its access
`hata.panel` for that panel instead of `admin.access` ([panels](panels.md)). The rest of this section describes the
admin.

- **Route:** `<admin path>/<key>`, named `admin.pages.<key>`, with the admin middleware (`web`, `auth`, `verified`,
  `can:admin.access`), plus the page's `routeMiddleware()`. Registered once every provider has booted, so a page a
  module adds in its `boot()` gets its route. A cached route list holds them.
- **Routes under a page:** a page's further routes are named `admin.pages.<key>.<name>` (Hata's own: the Themes page's
  `admin.pages.themes.settings` and `admin.pages.themes.preview.stop`, the Maintenance Actions and Logs pages'
  `admin.pages.maintenance-actions.run` and `admin.pages.maintenance-logs.chunk`, registered in `routes/admin.php`, which
  stay when the page is removed). The segment check of a page's key leaves them out.
- **Menu:** one lazy item per page, key `pages.<key>`, with the page's `navigationLabel()` (its `title()` by default), `navigationIcon()`, `navigationGroup()`, `navigationSort()` and `navigationParentItem()`. It shows
  to a user the page allows, and is current on `admin.pages.<key>`, `admin.pages.<key>.*` and the patterns of
  `navigationActiveRoutes()`. A page whose `shouldRegisterNavigation()` is false has no item (a tool opened from
  another page, such as the media batch pages); in a cluster it still has its tab.
- **Labels of a package's page:** `translationPrefix()` returns the package's translation namespace (`'hata-shop::'`): the
  title, the fields, columns, filters and actions are then read from `hata-shop::pages.<key>.*` and the page's own permission
  from `hata-shop::permissions`; `''`, the default, is the site's `hata_pages.php` and `hata_permissions.php`
  ([resources](resources.md), "Labels").
- **Authorization:** the trait `Hata\Pages\Concerns\GuardsPage` checks `allows()` on every request of the page, its
  first load and each Livewire update (a 403 otherwise), and sets the title from `title()`. Both are Livewire trait
  hooks, so a page's own `boot()` or `rendering()` neither skips nor replaces them. The base declares
  `#[Layout('hata::layouts.app')]`, which a subclass inherits.
- **Browser calls:** the base's public methods are the page's API for its code and views (`records()`,
  `getTableRecords()`, `getEloquentQuery()`, `table()`, `title()`, `permission()`, `cluster()`, `slug()`…), never the browser's: a Livewire
  call may reach only the base's actions (`sortBy`, `clearFilters`, the action runner's `mountAction`,
  `callMountedAction`, `unmountAction` and `mountedActionStep`, Livewire's pagination, the form's
  `saveAndGo`; a list's row actions are the runner's, `field` placement), listed in
  `Hata\Pages\BrowserCalls::ACTIONS`. Every other public method the base or
  its traits declare is refused as Livewire refuses a missing one (`MethodNotFoundException`), even where a page
  overrides it, so `$wire.getTableRecords()` cannot hand the browser every stored attribute of the records. A method a
  page adds of its own (a public `save()`, an action its view calls) is Livewire's to allow, as on any component: keep
  helpers that return records `protected`. Checked in a `before('call')` hook, ahead of Livewire's own. The rule is
  one for every engine component (`BrowserCalls::BASES`): the pages, the resource list (`ResourceListPage`) and form
  (`ResourceFormPage`), a theme's settings (`ThemeSettingsPage`), the media batch page and every widget base
  ([widgets](widgets.md), "Security"); a new public method on any of them is refused until it is listed in `ACTIONS`.
- **Record keys from the browser:** a key the browser sends is looked up within the page's scopes; on a model with an
  integer key, a key that is not an integer (`'abc'`, `'1.5'`, out of range) is a record that is gone (the shared
  toast), never a database error (`HasListExtensions::keyFits()`).
- **No bulk actions:** a page's table selects no rows, so `pages.*` and `pages.<key>` are not targets of
  `Hata::bulkActions()` (a registration mistake), and a forged bulk call is a 404.

## Clusters

A cluster groups pages shown as one menu entry and a bar of tabs, each tab its own page with its own permission
(Filament's cluster). A resource may be a tab too, beside the pages (`Resource::cluster()`, `slug()`; its routes, tab
and refusals: [resources](resources.md), "Resources in clusters"); everything below that says "page" holds for such a
tab through the `Hata\Pages\ClusterEntry` interface (`PageEntry` and `ResourceClusterEntry`: tab id, label, icon,
order, address, `opensFor()`, route patterns), which the redirect, the tab bar and the menu entry read. Hata's own
clusters: Site settings, Maintenance, the account's, and Blocks (All blocks, a resource group, and Positions, a page;
[blocks](blocks.md), "Admin").

- **Declaring.** A cluster is a class extending `Hata\Pages\Cluster`: `key()` (by default from the class name,
  `ReportsCluster` → `reports`), `title()` (abstract; a translation key or plain text), `navigationIcon()`
  (`squares-2x2`), `navigationGroup()` (`data`), `navigationSort()` (100), `subNavigationPosition()`
  (`Hata\Pages\SubNavigationPosition::Top`, or `Start`), `maxContentWidth()` and `contentAlignment()` (null: each
  page's own). It has no permission of its own. A page joins one with `cluster(): ?string` (the cluster's class; null by
  default) and `slug(): string` (its segment in the cluster; its `key()` by default, lowercase letters, digits and
  hyphens, checked for every page). A module adds a page to any cluster, a site's or another module's, by naming its
  class.
- **Registry.** `add()` makes the cluster once per class (`app()->make()`) and keeps it on the entry
  (`PageEntry::$cluster`). `Pages::clusters()` gives the clusters of the pages in the registry (removals and changes
  applied), by key, in the order of their first page; `Pages::pagesOf($clusterKey)` its pages in the menu's order
  (`navigationSort()`, or the order a `modify()` gave the entry).
- **Routes.** A page of a cluster is at `<admin path>/<cluster key>/<slug>` (`PageEntry::path()`), its route name still
  `admin.pages.<key>`. Each cluster gets one route `admin.clusters.<key>` at `<admin path>/<cluster key>`
  (`Hata\Http\Controllers\Admin\ClusterController`): a redirect to the first page of `pagesOf()` the user may open
  (`Pages::allows()`, a resource's list access), 403 when none. A forbidden tab hit directly is a 403 from the page's own guard. Cluster keys,
  page keys and the admin's own first segments share one space: the route check covers the cluster's segment, and
  `takenSegments()` leaves the `admin.clusters.*` routes out as it does `admin.pages.*`.
- **Refusals** (at once, `InvalidArgumentException`): a cluster class that is not a `Cluster`; a cluster key that is not
  lowercase letters, digits and hyphens, is a page's key (Hata's own pages' too, even removed), is a first segment of
  the admin's own pages, or is another cluster class's key; a page whose key is a cluster's key (its own cluster's
  too: "its key [reports] is the key of its own cluster … Give the page or the cluster another key."); a slug that is not
  lowercase letters, digits and hyphens; two pages of one cluster with one slug. A cluster's key stays held after its
  pages are removed, as a page's permission stays registered.
- **The lock.** One of Hata's own pages keeps its cluster as it keeps its permission: a `modify()` that changes it (to
  another cluster class or to none) throws at once ("The cluster of Hata's own page [key] cannot be changed."), and so
  does an `add()` of a `PageEntry` of its class with another cluster. `Pages::addOwnCluster($class)` (`@internal`,
  HataServiceProvider's, before the site's pages) locks a Hata cluster's key for good: another cluster class with that
  key is refused ("its cluster's key [key] is Hata's own cluster …"), and so is a page with that key.
- **Two pages at one address.** `add()` refuses a second slug in a cluster, but a site's `modify()` can still move a
  page into a cluster where its slug is taken (`$entry->with(cluster: new ReportsCluster)`); the routes then refuse it
  while they register ("The page [X] cannot have its route: its address [reports/sales] is already the page [Y].").
- **The menu entry.** One `AdminMenu` item per cluster replaces its pages' items: key the cluster's key
  (`Hata::menu()->modify('reports', …)` reaches it), label `title()`, icon, group and order the cluster's, route
  `admin.clusters.<key>` (the redirect above), shown to a user with `admin.access` who may open at least one of its
  pages (none: no item, and the address is 403), current on every page of the cluster and the routes named under them
  (`admin.pages.<key>` and `admin.pages.<key>.*`, a resource's `admin.<cluster key>.<slug>.*`), and where a resource of
  it says so (`Resource::activatesClusterMenu()`, the item's `current` closure, or'ed with the route match). A page in a cluster takes its place in the menu from the cluster:
  its own `navigationGroup()`, `navigationIcon()` and `navigationParentItem()` are not read; its `navigationSort()`
  orders the tabs.
- **The tab bar.** The page's `GuardsPage` hands its entry to the request's `Hata\Pages\ClusterNavigation` (scoped)
  when it renders; the app layout (`resources/views/layouts/app.blade.php`) draws `<x-hata::admin.tabs>` (name
  `cluster-tab`: the bar `data-test="cluster-tabs"`, each tab `cluster-tab-<page key>`, a resource's `cluster-tab-resources.<key>`) from it: the cluster's pages
  the user may open (`Pages::allows()`), in the menu's order, each a `wire:navigate` link to its page showing the page's `navigationIcon()` (when Flux has that icon), the page shown
  current. With `SubNavigationPosition::Top` the bar stands above the page at the page's width and alignment
  (`data-cluster-position="top"`); with `Start` it is a side list beside the page from `md` up and a scrolling row
  below (`data-cluster-position="start"`). With one tab the user may open no bar is drawn. A page's own view does
  nothing to get it. `<x-hata::admin.page-header>` shows the cluster's title above the page's
  (`data-test="page-cluster"`, as Filament's breadcrumb; not on a header with a link back), with one tab too.
- **Width.** A page in a cluster takes its width and alignment from its own `maxContentWidth()`/`contentAlignment()`,
  else the cluster's, else the panel's (`hata.panel.*`), else its natural width (`ContentWidth::resolve()` with the
  cluster). The bar above the page lines up with it: it takes the page's resolved width at the page's
  `naturalContentWidth()` (protected: a form with a side column 7xl, another form 3xl, else full; a page with a view
  of its own whose area is narrower overrides it).
- **`hata:cluster {name}`** writes `app/Hata/Clusters/<Name>Cluster.php` (`App\Hata\Clusters`, from
  `stubs/cluster.stub`; a trailing `Cluster` is dropped from the name) with `title()` the name as plain text (to be
  replaced by a translation key, such as `hata_pages.<key>.label`, on a site with several interface languages). It
  refuses a name that is no class name, an existing file, and a key that is a page's, a cluster's or a first segment
  of the admin's own pages, `pages` or `clusters` (the route names' segments) or `blocks` (All blocks', decision 114); it edits no other file (a cluster is reached through its pages' `cluster()`).
  `hata:page {name} --cluster=Reports` writes the page with `cluster()` returning `ReportsCluster::class`
  (`App\Hata\Clusters\ReportsCluster`, or the class named with its namespace) and prints its address under the
  cluster; a class that does not exist ("Write it first: php artisan hata:cluster Reports.") or is not a `Cluster` is
  refused, writing nothing.
- **Clusters with their own path.** `Cluster::path(): ?string` is the cluster's address from the site root
  (`'settings'`, `'staff/tools'`), or null (the default) for `<admin path>/<key>`; `Cluster::requiresAdminAccess():
  bool` (true by default) says whether its pages need `admin.access`. A cluster with a path is outside the admin:
  - its pages are at `<path>/<slug>` (`PageEntry::path()`), named `<cluster key>.<slug>` (`PageEntry::route()`;
    `PageEntry::underAdmin()` is false), and its redirect (`ClusterController`, as above) is at `<path>`, named
    `<cluster key>` (`Cluster::routeName()`, `admin.clusters.<key>` for a cluster under the admin);
  - their middleware is `web`, `auth`, `verified` (plus `can:admin.access` when `requiresAdminAccess()` is true),
    plus each page's `routeMiddleware()`; with `requiresAdminAccess()` false, `Page::allows()` (and so the guard)
    skips `admin.access` and still checks the page's permission, so a signed-in user without admin access opens it;
  - it has no admin menu entry (the site links it where it likes); the tab bar, the header's cluster title and the
    width work as for any cluster.
  Refusals: at once (`add()`), a path that is not lowercase letters, digits and hyphens with `/` between segments,
  and a cluster under the admin (no path) whose `requiresAdminAccess()` is false; while the routes register, a path
  whose first segment is the first segment of a route registered before the pages' ("The cluster [X] cannot have its
  routes: the first segment [login] of its path [login/extra] is already the route [login]."), and a cluster or page
  route name another route has ("… the route name [dashboard] is already taken."). The cluster's key stays in the one
  space of admin segments and page keys. `hata:page --cluster` prints the address from the site root.
- **Cost.** The cluster is made once per class while the registry is built, its checks code only (the registry and the
  route list); `clusters()` and `pagesOf()` read the entries, no query. A page outside a cluster costs nothing more
  (one registry lookup when it renders). The cluster's redirect runs the permission checks of its pages until one
  allows. A cluster page costs its page's cost plus the bar: one `Pages::all()` and one permission check per page of
  the cluster, on the user already loaded, and the menu entry's checks; no query (a test compares the queries of a
  cluster page and a page outside one); a page's `navigationIcon()` in the bar costs one `Flux::componentExists()`
  view-finder lookup per tab (no query).

### Site settings: `SettingsCluster` and `SettingsPage`

Hata's own Site settings are a cluster (`Hata\Pages\SettingsCluster`, key `settings`: `/admin/settings` redirects to
the first tab the user may open; title `hata::site_settings.title`, icon `adjustments-horizontal`, group
`administration`, sort 30, `SubNavigationPosition::Start`), registered with `addOwnCluster()`. Its pages are
`Hata\Livewire\Admin\Settings\{SiteSettingsPage, GlobalFieldsSettingsPage, LanguagesSettingsPage, ContentTypesSettingsPage, AccessSettingsPage,
MailSettingsPage, FormsSettingsPage, AnalyticsSettingsPage, AppearanceSettingsPage, MediaSettingsPage}` (keys `site-settings`, `global-fields-settings`, `languages-settings`,
`content-types-settings`, `access-settings`, `mail-settings`, `forms-settings`, `analytics-settings`, `appearance-settings`, `media-settings`; addresses
`/admin/settings/{site,global-fields,languages,content-types,access,mail,forms,analytics,appearance,media}`; routes `admin.pages.<key>`), Hata's own
pages (`addOwn()`: permission and cluster locked). There is no other settings page and no registry of settings
sections (decision 105). Details of each page: [site-settings](site-settings.md).

`Hata\Pages\SettingsPage` (Filament's name, from its spatie-settings plugin) is the base of a page whose form edits
site settings: each value field is named by a site setting key (`SiteSettings::define()`). Its defaults:
`cluster()` `SettingsCluster`, `permission()` `settings.edit`, `slug()` the key without `-settings`
(`ShopSettingsPage` → key `shop-settings` at `/admin/settings/shop`), `naturalContentWidth()` `3xl`.

- **Opening.** `mount()` fills the form with the values in effect (a key over a config path: that config, with the
  stored settings already applied; a stored-only key: `SiteSettings::value()`), through
  `mutateFormDataBeforeFill(array $data): array`, and keeps what it started with, in `getState()`'s shape, in the
  locked `$loaded`. A `TextInput::password()` field is never read nor filled.
- **Saving.** `save()`: `$this->form->getState()` (validation, the fields' casts), `mutateFormDataBeforeSave(array
  $data): array`, then `changedData(array $data): array`: the keys whose value differs from `$loaded` (compared as
  text, arrays as JSON) plus every typed secret (a `password()` field reaches the state only when something was typed),
  a blank as null (the row goes, `.env` takes over). `beforeSave(array $changed): bool` may stop it (a confirmation
  dialog); `persist(array $changed): void` stores it (`SiteSettings::put()` by default; Hata's pages call their
  actions), inside one transaction: a field error thrown there (`data.<name>`) rolls everything back. Then the secrets
  go back to empty, `$loaded` follows, the success toast `hata::site_settings.messages.saved`, and a full redirect to
  the page itself (the layout shows a new site name). Nothing changed: nothing written, the same toast. "Save and go"
  saves without the redirect and goes on. A page that stores keys together overrides `changedData()` (Email adds
  the whole SMTP connection when SMTP is chosen). Each page has its own Save; the unsaved-changes dialog of the shared
  form guards leaving a tab for another, and `/admin/settings` always lands on the first tab the user may open.
- **Checks while the form is built** (`formComponents()`, the page's form components before `Form::make()`): a value
  field whose name is not a defined key is a `LogicException` in `local` and `testing`, elsewhere it is left out of
  the form and a warning is logged once per process; an encrypted key on a field that is not a `TextInput::password()`
  is always a `LogicException`, so a secret never reaches the browser.
- **Adding a section.** A site or a module writes a `SettingsPage` (or any `Page` whose `cluster()` is
  `SettingsCluster::class`), defines its keys and lists the page in `config/hata.php` → `pages` or adds it with
  `Hata::pages()->add()`; it removes or changes Hata's own through the registry's `remove()`/`modify()`. The fixture
  `tests/fixtures/ShopSettingsPage.php` is one.
- **Cost.** The form is built on the page's own requests only; filling reads config and the settings already cached
  for the request (no query of the base's own). Each page adds its own: Site one for the stored share image and one
  for the preview; Access one for the roles with their permissions; Email none.
- **Messages.** A
  role the user may not assign is refused by the form with `hata::site_settings.messages.role_unavailable`
  (`disableOptionWhen()`'s message). The SMTP card is a six-column grid (`Section::columns(6)`: host 3, port 1,
  encryption 2, then login 3 and password 3; one column on a phone), and the site description counts "N / 160"
  (`Textarea::recommendedLength(160)`). Conditional fields (the SMTP card, the S3 connection, the custom colours, the
  optimization options, the "role opens the admin" warning) are `visibleJs()`/`hiddenJs()`: no request per change.
- **Tests.** `tests/Feature/Admin/Settings/SettingsPageTest.php` (the base, with the fixture
  `tests/fixtures/ShopSettingsPage.php`) and one test file per page.

## A page with a view of its own

A page that draws more than a table overrides `render()`. The shared pieces are there for it:

- `<x-hata::admin.page-header heading="…" description="…" back-url="…" back-label="…">` with an `actions` slot (and a
  `below` slot under the title, where a resource's form puts its translation chips): the same header as a resource's
  list and form. Since v0.32.0 it folds on a phone (each header action a button, an item of one "⋮" or by the width,
  "Actions" below) and the slots tell it what they hold: `<x-slot:actions :primary="n">` counts the slot's buttons
  that never fold (1 by default when the slot holds anything: a Save; `0` when it holds none), and
  `<x-slot:menu :auto="n" :always="m">` holds the page's own `<flux:menu.item>`s, first in the "⋮": `always` ones on
  every width, `auto` ones only on a phone (each such item carries `sm:hidden group-data-expanded/header-actions:hidden`
  and its button in `actions` `max-sm:group-data-collapsed/header-actions:hidden`, as the record form's dialog buttons
  do). The counts decide whether the "⋮" shows and whether anything folds (nothing does with a single item);
- `{{ $this->table }}`: the page's declared table (`table()`, `filters()`, `recordActions()`, `recordClasses()`,
  and a module's additions under `pages.<key>`) where the view wants it, as `{{ $this->form }}` draws the form: the
  filters, the rows with their inline actions and "⋮" menu, the confirmation dialog, pagination and the empty state.
  It is a `Hata\Tables\TableView` (an `Htmlable`, built by `makeTableView()` from the page's list state on each read;
  the trait `Hata\Tables\Concerns\InteractsWithTable`), the same renderer as the default view's and a resource's
  list. A page whose `table()` has no columns has no `$this->table` (a `LogicException`);
- `<x-hata::admin.table :columns :records :sort-by :direction :filtered>` with a `toolbar` slot: the same card,
  header, rows, pagination and empty state as a resource's list, without the checkboxes and the "⋮" menu. It takes
  column definitions (`TextColumn`, …) and a paginator, and optional `empty-heading`, `empty-text` and `empty-icon`;
- `tableRecords(Builder $query, array $columns, int $perPage = 25, ?array $defaultSort = null)` (from the trait
  `WithRecordTable`): a page of any query, with the columns' eager loads and the chosen sort;
- `$sort` and `$dir` (kept in the address), `sortBy($key)` and `tableSort($columns)`.
- header and footer widgets, drawn by the page header and the central area below, with no call ("Header and footer
  widgets");
- `<x-hata::admin.content :width="$this->contentWidth()">` around the view: the page's width and alignment
  (`maxContentWidth()`, `contentAlignment()`, else the panel's) and the header toggle's state; the default view draws
  it ([admin-extensions](admin-extensions.md), "Content width and alignment").

```php
public function render(): View
{
    $columns = [TextColumn::make('name')->sortable(), TextColumn::make('equipment_count')->counts('equipment')];

    return view('hata.pages.categories', [
        'columns' => $columns,
        'records' => $this->tableRecords(Category::query()->whereNull('parent_id'), $columns, 10),
    ]);
}

public function tableDefaultSort(): ?array
{
    return ['name', 'asc'];
}

public function export(): StreamedResponse // the page's own action, called by the button below
{
    return response()->streamDownload(function (): void {
        foreach (Category::query()->whereNull('parent_id')->orderBy('name')->lazy() as $category) {
            echo $category->name, "\n";
        }
    }, 'categories.txt');
}
```

```blade
{{-- resources/views/hata/pages/categories.blade.php --}}
<x-hata::admin.content :width="$this->contentWidth()" class="space-y-6">
    <x-hata::admin.page-header :heading="$this->title()" description="Top-level categories">
        <x-slot:actions>
            <flux:button variant="primary" icon="arrow-down-tray" wire:click="export">Export</flux:button>
        </x-slot:actions>
    </x-hata::admin.page-header>

    <x-hata::admin.table :columns="$columns" :records="$records" :sort-by="$sort" :direction="$dir" />
</x-hata::admin.content>
```

A page whose `render()` reads another model's query through `tableRecords()` should answer `tableDefaultSort()`
(as above) or pass the default sort: otherwise, when the page has a `table()`, its own `defaultSort()` (by `$model`'s
key) is used for the other query too. A page without a table is a plain view under the shared header.

### A page with code of its own

A page that has a form and also actions of its own keeps the shared form and adds to it: it overrides `render()`, draws
the shared pieces where it wants them, and puts its own markup around them.

- `render()` returns its view. Inside it `{{ $this->form }}` prints the form (`<form id="page-form">`, the cards, the
  Save bar, the leave dialog), `@include('hata::partials.admin.page')` prints the default page (header with Save,
  then the form) when nothing but a dialog is added, and a header of its own uses
  `<flux:button type="submit" form="page-form">` for Save.
- The page's own actions are public methods of the class (`addLanguage()`, `toggleContentType()`, `sendTestEmail()`).
  They run under the page's guard like `save()`, and a method the browser may call must be allowed in
  `BrowserCalls` (the page's own methods are, the base's API is not).
- **Dialogs go outside the form**: a `<flux:modal>` or `<x-hata::confirm-modal>` sits beside the form in the view, not
  inside `<form id="page-form">`, so that its buttons never act as the form's, with its state on the page
  (`#[Locked]` for what a request must not forge).
- Examples: Languages and Media settings (`hata::admin.settings.languages` draws its own header, the language list and
  its dialogs around `{{ $this->form }}`; `hata::admin.settings.media` is the default page plus one confirmation
  dialog), the Themes settings page (its own header, notes and back link around `{{ $this->form }}`) and the
  Maintenance pages (a view of their own, no form).

## Header and footer widgets

Every page, whatever its view, draws header widgets under its page header and footer widgets after its content
(Filament's names; [widgets](widgets.md), "Header and footer widgets"):

- `getHeaderWidgets()` and `getFooterWidgets()`: widget classes or `WidgetEntry`s, none by default (no grid drawn);
  `getHeaderWidgetsColumns()` and `getFooterWidgetsColumns()`: a number (from `lg`) or per breakpoint, 2 by default.
- Each widget is told the page table's active filters as `$tableFilters` (read only when a widget is drawn).
- A module adds its own with `Hata::widgets('pages.<key>')` (or `pages.*`); the page's own come first, so a module's
  `modify()` and `remove()` reach them by key.
- A page with a view of its own gets them with no call: the shared page header draws the header grid, the central
  area (`<x-hata::admin.content>`) the footer grid (and the header grid when there is no page header), and a bare
  view gets both inside its root element (`PageWidgetsFallback`). `widgetGrids()` (protected) is the one method behind
  them.
- Hata's own pages take them too: the settings pages (`pages.site-settings`, …), Maintenance
  (`pages.maintenance-actions`, `-journal`, `-logs`), Themes, Positions (`pages.block-positions`), the account pages
  (`pages.profile`, `security`, `appearance`, `language`), a theme's settings (`pages.theme-settings`). The panel's
  dashboard does not (`pages.dashboard` is refused); a second dashboard does.
- Cost: none for a page without widgets (the registry is skipped: same queries, no markup); with widgets, code to
  resolve them and each widget's own cost.

## A page with a form

A page declares a form as a resource does, with `form()` (fields and `Section`s, [forms](forms.md)), and handles it as
a Filament page does: the form's state is the public array `data`, `mount()` fills it, and the page's own public
`save()` reads the validated values and stores them where it likes (a settings row, a model, an API). The form core is
the resource form's (`Hata\Forms\Form`, `Hata\Forms\Concerns\InteractsWithForm`, which every page uses), so a page's
form draws and behaves as a resource's.

```php
namespace App\Hata\Pages;

use App\Models\CompanyProfile;
use Hata\Forms\Components\{DatePicker, MediaFile, RichEditor, Section, Select, TextInput, Toggle};
use Hata\Notifications\Notification;
use Hata\Pages\Page;

class CompanyProfilePage extends Page
{
    public function form(): array
    {
        return [
            Section::make('hata_pages.company-profile.sections.company')->schema([
                TextInput::make('name')->required(),
                Select::make('country')->options(CompanyProfile::COUNTRIES),
                DatePicker::make('founded_on'),
            ]),
            RichEditor::make('about')->toolbarButtons(['bold', 'italic', 'link']),
            Section::make('hata_pages.company-profile.sections.brand')->schema([
                MediaFile::make('logo_id')->accept('image'),
                Toggle::make('show_in_footer'),
            ])->aside(),
        ];
    }

    public function mount(): void
    {
        $this->form->fill(CompanyProfile::current());   // a Model or an array; nothing → every field empty
    }

    public function save(): void
    {
        $profile = CompanyProfile::current();
        $state = $this->form->getState();                // validated, cleaned, ready to store

        $profile->forceFill($state)->save();
        $this->form->recordMediaUsages($profile, $state); // optional: the media library names the page

        Notification::make()->title(__('hata::forms.saved'))->success()->send();
    }
}
```

- **`$this->form`** is the page's form, built once per request from `form()` and bound to the page (Filament's
  technique: the component's `__get`, since the name `form()` is taken by the declaration). It is built on the page's
  own requests only, never when the page registers, so `form()` may read options from the database.
- **`fill(array|Model|null $state = null)`**: sets `data` from stored values. No argument or null: every field's empty
  value. An array (what `getState()` returned): each field takes its value through its `toForm()`; a key the array
  lacks takes the empty value. A model: each field reads its attribute (a cast date as `Y-m-d`, a backed enum as its
  value). When the page's `mount()` fills nothing (`data` still empty after it), Hata fills the empty values itself,
  so a form needs no `mount()` and its inputs are always bound.
- **`getState(): array`**: validates `data` with the form's rules (the fields' labels in the messages), then returns
  `name => stored value` through each field's `toStorage()`: rich text cleaned for the field's toolbar, numbers cast,
  empty → null, a repeater's rows with their declared sub-fields only. A `Placeholder` and any key the form does not
  declare (a forged `data.x`) are left out. It writes nothing. On failure the errors go under the fields
  (`data.<name>`), the browser scrolls to the first one, and the `ValidationException` stops the page's `save()`. Each call first clears the
  component's errors, so it reports what is wrong now (an error `save()` added before calling it goes too).
- **`recordMediaUsages(Model&UsesMedia $owner, array $stored)`**: records the files of the form's media fields
  (`MediaFile`, `Gallery`, the images in `RichEditor`) as used by the model (`MediaUsage::sync()`), so the media
  library names it, links to it and empties its value when a file is deleted. Optional: a page that stores elsewhere
  skips it, and its files are then not recorded as used.
- **`save()` is required**: a page whose `form()` holds a field and that has no public `save()` is refused when its form
  is built (`LogicException`: "The page [company-profile] declares a form but no public save() method."). The toast is
  the page's own: `Notification::make()->…->send()` in `save()`, also when "Save and go" called it (the toast shows on
  the form's page, and the browser then navigates, the persisted toast stack keeping it); a `save()` that redirects
  on its own sends it the same way (spec notifications). A `Placeholder` counts as a field here: a form made only of
  `Placeholder`s still needs a `save()` (an empty one will do) and is drawn with Save, the sticky bar, Ctrl/Cmd+S and
  the leave dialog, though it holds no values; for information alone, a view of its own (or an info card) fits better.
- **Labels**: a field's label is the site's `hata_pages.<key>.fields.<name>` unless it sets one with `label()` (a
  list's items under it: `….fields.<name>.fields.<sub>` for a row, `….fields.<name>.blocks.<block>.label` and
  `….blocks.<block>.fields.<sub>` for a builder's block, the list's own label then the group's `label`); a
  `Section`'s heading is its key, translated; a `Placeholder` has a heading only when that line exists.
- **What a page form accepts**: the fields a resource takes, without the relationship ones (`Select::relationship()`,
  `Repeater::relationship()`), `unique()` and `searchable()` (a `Select`'s `searchableInList()`; its `searchable()`,
  the dropdown's search, applies, decision 98), which need a resource's model; not `Link`, `MenuItems`,
  a `Repeater` with a `Link`, a `Builder` with a `Link` in a block, or `shared()`. Each of these is refused when the form is built
  (`Form::make()` through `Field::problemIn(FormPlace::Page)`, decision 97), with an `InvalidArgumentException`
  naming the field and the page: `The field [vat] of the page [company-profile] uses unique(): only a resource's field
  may (it checks the resource's table). Remove unique().` `default()`, `placeholder()`, `helperText()`, `aside()` and
  `disabled()` apply ([forms](forms.md), "The common field API"): a disabled field is drawn disabled and left out of
  `getState()`, so the page's save never writes it. `translatable()` applies as in a theme's settings: one input per
  content language, and `getState()` gives the field's value as the map `locale => value` ([forms](forms.md), "A
  value per language"). A `Placeholder` that shows nothing is refused when the form is built; it gets
  `$record = null` and a `FormContext` with the target `pages.<key>`, the signed-in user and `creating` false.
  `Section::inModal()` and `inMenu()` apply (v0.32.1; [forms](forms.md), "A section in a dialog"): the shared page
  header offers the section, before Save or in "⋮", under a view of the page's own too, and its flyout is drawn inside
  the form. A module's form card of the area `modal` is still drawn as a `side` card on a page.
- **The default view** (`hata::partials.admin.page`) draws the header with Save (`type="submit" form="page-form"`),
  then the form (`{{ $this->form }}`), then the table when `table()` has columns. The central area is `7xl` when the
  form has a side column (`aside()`), else `3xl`, unless `maxContentWidth()` says otherwise, as a resource's form.
- **`{{ $this->form }}`** (`Form::toHtml()`, the partial `hata::partials.admin.forms.form`) draws
  `<form id="page-form" wire:submit="save">` with the cards of the main and side columns (each `Section` a card with
  its heading, loose fields sharing one), the sticky Save bar, the leave dialog and, with rich text, the detached
  image picker. A page with a view of its own prints it under its own header, whose Save is
  `<flux:button type="submit" form="page-form">`.
- **In the browser** (the Alpine component `adminForm`, shared with the resource form): Save in the header and the
  bar and Ctrl/Cmd+S (not while a dialog is open) submit the form; the "unsaved" mark compares `data` (rich text by its
  editor's own report) with what the page opened with; after a request in which `getState()` passed and that ended
  with no error and no redirect, the server dispatches `record-saved` (no title: the page's stays) and the mark
  clears; leaving with unsaved changes inside the admin opens the dialog (Leave / Cancel / Save and go), a reload or a
  closed tab the browser's own prompt. "Save and go" calls `saveAndGo($url)`: the page's `save()`, then, when it added
  no error and did not redirect itself, it sets `finished` and dispatches the browser event `form-leave` with `url`:
  the address the user was leaving for when it is on this site, else the page. An address is this site's when it
  starts with the site's root, or with one `/` and holds no control character (a browser drops a tab or a line break,
  so `/\t/evil.test` would be `//evil.test`) and no backslash (`localUrl()`, shared with the resource form).
  `adminForm` then navigates there itself (`Livewire.navigate()`), as the entry form does: the toast of the page's
  `save()` shows on the form's page and stays through the navigation in the persisted toast stack. The server does
  not redirect: a sidebar link is `wire:navigate`, whose target Livewire prefetches on mousedown, before the save, and
  a redirect lands on that prefetched page, which never draws a toast left in the session.
- **Form cards** (`Hata::formCards()`, [admin extensions](admin-extensions.md)): `formCardTarget(): ?string`, null by
  default (no registry lookup), names the target whose cards the page's form draws in the card frame: top before the
  form's cards, main after them, side in the side column (after main when the form has none). The page then fills
  them in `mount()` (`$this->mountExtensions($record)`), validates them with its form in `save()`
  (`$this->validateWithCards(fn () => $this->form->getState())`, null when either failed) and saves them inside its
  transaction (`FormCardFailed::guard(fn () => $this->saveExtensions($record))`; `showCardFailure()` on failure), and
  gives `formCardRecord(): ?Model` (null by default), the record an information card is shown with. The form's
  `FormContext` target is then `formCardTarget()` instead of `pages.<key>`. The account's Profile page does this for
  `profile`.
- **Rows, blocks and media**: a plain `Repeater`'s and a `Builder`'s row actions (`add`, `delete`, `clone`, `reorder`,
  `collapse` in the runner's `field` placement, by the list's path: [content](content.md), "Fields" → "Repeater" and
  "Builder"), a field's `suffixAction()` and `hintAction()` ([forms](forms.md), "Field actions"), rich text
  in rows and blocks, the media pickers (upload
  included) and the rich text editor are the resource form's.
- **Authorization**: every Livewire call of the page (`save`, `saveAndGo`, the row actions) passes `GuardsPage` first,
  as every request of the page does; `saveAndGo()` never leaves the site.

The demo's `App\Hata\Pages\CompanyProfilePage` (`/admin/company-profile`) is a full example over the model
`CompanyProfile`.

## The page table

- **Sort.** A click on a sortable column's header sorts ascending; a second click flips the direction. The column of
  the default sort flips on the first click. Only a sortable column of the table sorts; anything else in the address
  or a forged `sortBy()` falls back to the default order.
- **Filters.** The same selects as a resource's list; only a value that is one of a filter's options counts. A change
  resets the page.
- **Sort names.** A column of the model's table is sorted by its qualified name (`quote_requests.status`), so a join
  cannot make it ambiguous. A name the query's select list gives a value of its own is sorted by its bare name: an
  alias (`selectRaw('count(*) as total')`, `select('maker_id as maker')`, a `selectSub`) or a raw select that is the
  bare name. So a grouped report sorts by its aliases, on SQLite, MySQL and PostgreSQL alike:

  ```php
  public function table(): array
  {
      return [TextColumn::make('month')->sortable(), TextColumn::make('status'), TextColumn::make('total')->sortable()];
  }

  public function getEloquentQuery(): Builder
  {
      return parent::getEloquentQuery()->selectRaw("strftime('%Y-%m', created_at) as month")->selectRaw('status')
          ->selectRaw('count(*) as total')->groupByRaw("strftime('%Y-%m', created_at), status");
  }

  public function defaultSort(): array
  {
      return ['month', 'desc'];
  }
  ```

  Hata reads only the select list (no schema query), so an alias must be written with `as`. The month expression
  differs per database (`date_format(created_at, '%Y-%m')` on MySQL, `to_char(created_at, 'YYYY-MM')` on PostgreSQL).
- **The default sort on a grouped query.** A query that has groups, is `distinct` or has unions can be ordered only
  by what it selects or groups by. There the default sort is applied only when the select list names it (a column of
  the model's table, unqualified or qualified with that table; `*` or `<table>.*`, which name every column of the
  model's table; an alias; a bare raw select) or the query groups by it. Another table's column (`makers.name`) does
  not name the model's `name`. Otherwise the default sort is left out, the query keeps its own order, and the header
  shows no sort arrow (`tableSort()` called after `tableRecords()`, as the page's view does, shows a sort only when it
  was applied). So a grouped page that keeps the inherited `defaultSort()` (the key) draws in its own order instead of
  failing, and `->select('orders.*')->distinct()` over a join is sorted by its default as usual.
- **Unions.** A union's order can name only the result's columns, so every sort of a union uses the bare name, and
  the chosen or default sort comes before the union's own order. A union's columns cannot be qualified: a name both
  parts select under another table's name still sorts by the result's column of that name.
- **Tie-breaker.** The table orders by the qualified key last, in the sort's direction, so its pages neither repeat
  nor skip a row when values tie. It is skipped on a query that has groups, is `distinct`, has unions, or selects
  columns without the key (a raw select included), since PostgreSQL and MySQL's `ONLY_FULL_GROUP_BY` refuse it
  there. Such a query should order by something unique itself (a grouped report's aliases are usually unique
  together: sort by one, and let the query's own `orderBy` follow).
- **Cost.** The page query, the count, one query per eager-loaded relation, whatever the number of rows; a relation
  filter's options add one query. The page of records is read once a request (`getTableRecords()`, read again after
  a row action) and the columns and filters once (`listColumns`, `listFilters`, resolved from the registries). A
  filter's options must stay lazy (a closure, as Hata's relation filter's are): the registry, and with it every
  page's `filters()`, is built on every admin request, so options read eagerly in `filters()` would cost a query on
  requests that are not the page's.

- **Tabs.** `getTabs()`, `getDefaultActiveTab()` and `protected static bool $automaticTabs` work as a resource's list's
  ([resources](resources.md), "The list", "Tabs": `Hata\Tables\Tab`, `TabSet`, the trait `HasListTabs`): an override
  map over the one built-in tab, `all`, so a page that adds a tab gets All and its tab (a page without a table, its
  compiled columns, has no tabs at all, whatever a module adds); `$automaticTabs = false` makes
  the map the whole list. The open tab is `$activeTab`, `?tab=` in the address (left out for the default tab); a
  module changes the tabs with `Hata::tabs('pages.<key>')` or `pages.*`. With two tabs or more the page's view draws
  the bar over the table (`partials/admin/lists/tabs`; a page with a view of its own includes it with `tabs()`,
  `tabCounts()`, `openTabKey()`). On a table of `getEloquentQuery()` the open tab's `modifyQueryUsing()` narrows the
  table and its row actions, and the counted tabs (`badge()` with no argument; the built-in All) are one query with a
  scalar subquery each (`tabCounts()`), with the filters but not a rows-only one. On a table of `records()` there is no
  query: `records()` reads the open tab's key in `$this->activeTab` and narrows its array itself, `modifyQueryUsing()`
  is not applied, All is not counted, and a tab with `badge()` and no argument is refused (`LogicException`, naming the
  page and the tab: give it a value or a closure), and so is a `Tab::trash()` on an array or on a model without
  `SoftDeletes`. A page with one tab draws no bar, counts nothing and leaves `$activeTab` and the address as they are,
  so a form's tabs kept under `?tab=` (`persistTabInQueryString()`) are not disturbed; a page with a tab bar and form
  tabs kept under `tab` is refused (`LogicException` naming the page and the form's tabs: give the form's another
  key).

  ```php
  public function getTabs(): array
  {
      return ['strong' => Tab::make('Strong')->modifyQueryUsing(fn (Builder $query) => $query->where('power', '>', 100))->badge()];
  }
  ```
- **Empty state.** `emptyStateHeading()`, `emptyStateDescription()`, `emptyStateIcon()` (Filament's names, each
  `?string`, a text or a translation key and a Flux icon name) give the table's empty state while nothing is searched
  or filtered; null (the default) for "Nothing to show", its line and an inbox. A search or filter that finds nothing
  keeps Hata's text ([resources](resources.md), "Empty state").
- **Row classes.** `recordClasses(): ?Closure` (Filament's name) returns a `Closure(Model): string|array|null`: the
  classes of a row (an array as Blade's `@class` takes it, `['ring-2' => $record->active]`), null for none. It is
  called on the live page when the table is drawn, so `$this` is the page serving the request (its state, as a
  record action's closures). Called once per row: keep it free of queries. A site's classes must exist in its own
  CSS; Hata's own are compiled into `dist/`.

  ```php
  public function recordClasses(): ?Closure
  {
      return fn (Model $record): ?string => $record->getKey() === $this->active ? 'ring-2 ring-accent' : null;
  }
  ```

## Card grid

`contentGrid(): array|string|null` (Filament's name) draws the table's records as cards instead of rows, on a page and
on a resource's list alike (the same renderer, `{{ $this->table }}`):

```php
public function contentGrid(): array|string|null
{
    return ['md' => 2, 'xl' => 3];   // columns per breakpoint: sm, md, lg, xl, 2xl, 1 to 12; one column below the first
    // or 'cards': cards of a fixed width (cardWidth()), as many as fit
}

public function cardWidth(): ?string   // the width of 'cards'; null: the panel's hata.panel.card_width ('22rem')
{
    return null;
}
```

- **Values.** Null (the default) keeps the table. A breakpoint other than `sm`, `md`, `lg`, `xl`, `2xl`, a count
  outside 1–12, an empty array, a string other than `'cards'`, and a card width that is not a number with `rem`, `px`,
  `em` or `ch` (it goes into an inline style; `cardWidth()` or `hata.panel.card_width`) are refused with an
  `InvalidArgumentException` naming the page or the resource, when it registers and when the grid is drawn
  (`Hata\Tables\ContentGrid`). The breakpoint classes (`grid-cols-1`, `md:grid-cols-2`, …, every `sm:` … `2xl:` count)
  are compiled into Hata's `dist/`; `'cards'` is an inline `grid-template-columns: repeat(auto-fill, minmax(min(100%,
  W), W))`, so a card is narrower only on a screen narrower than it. The panel width is the config line
  `hata.panel.card_width` ([package](package.md) → Config); `'cards'` is Hata's addition, Filament has only the
  breakpoint form.
- **A card** draws the table's columns in their order, each on its own line, without labels (a card has no header):
  text wraps, an empty value draws nothing. The first column with text is the card's title (medium, the base size): on
  a resource it links to the record's edit page as the first column of a row does, with the translation chips under
  it. An image column `imageWidth('100%')` that comes first spans the card's top edge to edge (the Themes screenshot).
  The checkbox (a list with bulk actions) sits in the card's top-left corner, with "Select every record on the page"
  above the grid and the bulk bar as in the table; the "⋮" menu (when the list has menu actions) in the top-right
  corner; the inline record actions (`button()`, `link()`, `iconButton()`) in the card's footer, right-aligned.
  `recordClasses()` adds its classes to the card. Pagination is under the grid; the empty state is the table's.
- **Layout components.** `Hata\Tables\Columns\Layout\Stack::make([...])` (one under another; `space(1|2|3)`) and
  `Split::make([...])` (side by side; `from('sm'|'md'|'lg'|'xl')` keeps them one under another below that breakpoint)
  arrange the columns in the card, nested as needed; in a `Split` a column takes the free width unless
  `->grow(false)` (Filament's names). They are accepted only with `contentGrid()`: a table whose `contentGrid()` is
  null refuses them when it registers ("layout components need contentGrid()": a table stays tabular). The columns
  inside are compiled into the list registries in their order, as flat ones are, so a module changes or removes them
  by name; the arrangement is kept by the registry (`Pages::layout()`, `Resources::layout()`) and a column a module
  adds to a grid table is drawn after it, on its own line.

  ```php
  public function table(): array
  {
      return [
          ImageColumn::make('screenshot')->imageWidth('100%')->imageHeight('auto')
              ->extraImgAttributes(['class' => 'aspect-[3/2] object-cover'])->placeholder('swatch', 'No screenshot'),
          Split::make([TextColumn::make('name')->sortable()->weight('semibold'), TextColumn::make('status')->badge()->grow(false)]),
          TextColumn::make('meta')->color('gray')->size('sm'),
      ];
  }
  ```

- **Sort.** A grid has no column headers, so a select of the sortable columns' labels and a direction toggle stand in
  the toolbar beside the filters; both call `sortBy()` (the same `sort` and `dir` in the address). While the default
  order is not a sortable column the select shows "Default order" and there is no toggle.
- **Card look.** Rounded, bordered, white (`zinc-900` in the dark), as the Themes cards; the body padded, the title
  first. A site's classes (`recordClasses()`, `extraImgAttributes()`) must exist in its own CSS.
- **Cost.** As the table: one card per record instead of a row, the columns' values read once per card; nothing more
  is read. A table without `contentGrid()` draws as before.

## A table of an array

A page whose records do not come from a query (files on disk, a manifest, an external API) declares `records()`, as
Filament 5's custom data, instead of `$model` and `getEloquentQuery()`:

```php
final class PluginsPage extends Page
{
    public static string $model = PluginRecord::class; // optional: a Record subclass with $casts and accessors

    public function table(): array
    {
        return [TextColumn::make('name')->sortable(), TextColumn::make('released')->date(), IconColumn::make('active')->boolean()];
    }

    public function filters(): array
    {
        return [SelectFilter::make('kind')->options(['theme' => 'Theme', 'module' => 'Module']), TernaryFilter::make('active')];
    }

    /** @return array<string, array<string, mixed>> */
    public function records(): array
    {
        return ['aurora' => ['name' => 'Aurora', 'released' => '2026-03-01', 'active' => true, 'kind' => 'theme'], ...];
    }
}
```

- **Keys and records.** The array's keys are the records' keys (strings or ints), each value the record's attributes;
  a `Collection` works the same. Only the rows of the page shown are wrapped, each in `$model` (by default
  `Hata\Tables\Record`): an Eloquent model that is never saved (no table, `$guarded = []`, no timestamps, `exists`
  false), its key the array key under the name `key` (an `int` key type when every key of the array is an int, else
  `string`), its raw attributes the row's. So columns, filters and row actions are written once, `fn (Model $record)`,
  for a query or an array, `$record['name']` works too, and a page moves from one to the other without touching its
  columns. `save()`, `update()`, `delete()`, `push()` and `forceDelete()` throw a `LogicException` ("A record of an
  array table cannot be saved: save it where its data comes from."), and so does every query of one (`query()`,
  `newQuery()`, `create()`, `destroy()`, `increment()`, `decrement()`, `incrementEach()`: Eloquent would run them,
  unscoped, on a table named after the class). A row's own `key` attribute is replaced by the array key.
  `Record::fromArrays($rows, $class)` wraps rows
  by cloning one prototype per call (~0.5 ms per 1000 rows). Code copied from Filament's docs typed `array $record`
  fails with a `TypeError`: Hata's records are models.
- **Hata filters, sorts and pages an array** (Filament leaves it to the closure): the active filters (each kind's
  `TableFilter::$applyToCollection` on the raw row: a select keeps the rows equal to the chosen option, a ternary the
  truthy or the falsy ones, a date filter those in the range, a `Y-m-d` value compared as a calendar day of the
  admin's timezone, anything else parsed by `Date::parse`), then the chosen sortable column's raw value (`data_get`)
  or `defaultSort()`, which defaults to null here, the array's own order; nulls last, ties broken by the key in the
  sort's direction. A ternary filter compares PHP truthiness (the string `'false'` counts as true: give booleans), and
  the sort compares the column's raw value, so a module column's own sort closure (a query's) is not used here.
  Then the page is sliced (`perPage()`); a page past the last is empty, as a query's. All in
  `WithRecordTable::tableRecordsFrom(array|Collection $rows, $columns, $perPage, ?$defaultSort, $activeFilters,
  $recordClass)`, which a page with a view of its own may call too. A module's filter without `applyToCollection` on
  an array page throws a `LogicException` once a value of it is chosen.
- **A paginator** returned by `records()` means the page did it all itself (an external API that pages): Hata only
  wraps its items, keeping its total (the header's count), page size and current page. The page reads what it needs
  from its own state: `$this->sort`, `$this->dir`, `$this->filters`, `$this->getPage()`, `$this->perPage()`.
- **Row actions** find the record by key in the whole `records()` array (not only the filtered page), or in the
  current page of a returned paginator; a key outside it runs nothing and answers with the danger toast
  `hata::common.actions.record_gone` ("Actions").
- **Refused** when the page registers: a `$model` that is not a `Record`, a relation filter, a `counts()` column, a
  related column ("Registering"). A page with `table()` columns and neither `$model` nor `records()` is refused too;
  `Record` is the records' class only on a page that declares `records()`.
- **Cost.** No query from Hata; `records()` is called once per request for the table (and once more for a row
  action's lookup), and only the shown page's rows are wrapped.

## Actions (v0.30.0)

A page runs actions on Hata's one runner ([admin-extensions](admin-extensions.md), "Actions"): header actions
(`getHeaderActions()`, in the title row), form actions (`getFormActions()`, in the bar under a page's form: Hata's
`save`, `Hata\Actions\SaveAction`, the form's submit, changed or dropped by key as any built-in; a module's
`Hata::formActions('pages.<key>')`), and on its table record actions (`recordActions()`) and toolbar actions
(`toolbarActions()`, in the search and filters row). Each is a `Hata\Actions\Action` with Filament's names:

**Save is enforced.** A page with a form saves only through its form's `save` action: the page's own `save()`
called from the browser, and "Save and go" of the leave dialog, first find it in the runner's form list and refuse with
a 403 when the form has none (`'save' => false`), or it is hidden, refused (`authorize()`) or disabled, as any action
(one compile of the form list per request, which the bar draws anyway; a page without a form keeps its `save()` as it
is). The form's submit (Save, Enter in a field, Ctrl/Cmd+S) calls `save()` directly for a plain Save, one request; a
Save with a modal (`requiresConfirmation()`, `schema()`) or hooks (`before()`, `after()`) is mounted through the runner
instead (Filament's), whose call runs the hooks around `save()`; a save its validation refuses closes the modal, shows
the errors on the page's fields and runs no `after()`. Such a Save offers no "Save and go" in the leave dialog (a 403
from the server too), and a form without a Save to run submits nothing. A read-only form has no form actions, so no
Save.

```php
use Hata\Actions\Action;
use Hata\Actions\ActionGroup;

public function getHeaderActions(): array
{
    return [
        Action::make('import')->icon('arrow-up-tray')
            ->schema([TextInput::make('url')->required()->url()])
            ->action(fn (array $data): string => $this->import($data['url'])),
    ];
}

public function recordActions(): array
{
    return [
        Action::make('settings')->icon('adjustments-horizontal')->iconButton()
            ->url(fn (Model $record): string => route('admin.pages.themes.settings', $record->getKey())),
        Action::make('preview')->icon('eye')
            ->action(fn (Model $record) => $this->preview($record->getKey())),
        Action::make('activate')->button()->color('primary')
            ->requiresConfirmation()->modalHeading('hata::themes.activate.heading')
            ->modalDescription(fn (Model $record): string => __('hata::themes.activate.confirm', ['name' => $record->name]))
            ->action(fn (Model $record): string => $this->activate($record->getKey()))
            ->hidden(fn (Model $record): bool => $record->active),
        ActionGroup::make([Action::make('copy')->action(fn () => …), Action::make('archive')->action(fn () => …)]),
    ];
}
```

- **Names and labels.** `make($name)` takes a camelCase name (`^[a-z][a-zA-Z0-9]*$`, it travels in `wire:click`).
  Without `label()` the label is the site's `hata_pages.<key>.actions.<name>`, else Hata's `hata::actions.<name>`,
  else the name in sentence case (`archiveAll` → "Archive all").
- **Where it is drawn (decision 35).** A record action without `button()`/`link()`/`iconButton()` goes into the
  row's "⋮" menu (a `danger` one in red); with them it is drawn inline before the "⋮"
  (`partials/admin/lists/record-actions`), a group as a dropdown. A url action is a link (`wire:navigate`, unless it
  opens a new tab: `openUrlInNewTab()`, or `url($url, true)`). Header and toolbar actions are buttons by default.
- **Button or "⋮" in the header** (v0.32.0; the owner's call: many header buttons look ugly). A header action that
  does not choose is a button from `sm` up and an item of the header's one "⋮" menu on a phone (a `primary` one, and
  the page's Save, stay buttons); `inMenu()` puts it in "⋮" on every width, `inMenu(false)` keeps it a button on every
  width. A header `ActionGroup` in its default "⋮" look joins that one menu, set apart; a `button()` group stays a
  group. The "⋮" shows on every width when anything is always in it, else only on a phone when something folds; with
  one item nothing folds. Below `sm` the width toggle is hidden. Markers: `header-action-<name>` (a button, or an
  item always in "⋮"), `header-menu-action-<name>` (a folded action's item), `action-<name>` (a merged group's item),
  `header-more`, `header-more-button` ([resources](resources.md), "The header's "⋮" menu").

  ```php
  public function getHeaderActions(): array
  {
      return [
          Action::make('import')->color('primary')->action(fn () => …),          // a button on every width
          Action::make('export')->action(fn () => …),                             // a button; on a phone in "⋮"
          Action::make('purge')->color('danger')->inMenu()->action(fn () => …),   // always in "⋮"
      ];
  }
  ```
- **Compiled per request.** The page's maps go through `ActionList::compile()` with the target `pages.<key>` (lines
  `hata_pages.<key>.actions`), so a module adds, changes or removes a page's actions with `Hata::recordActions()`,
  `Hata::toolbarActions()` and `Hata::headerActions('pages.<key>')`. A mistake (a `BulkAction` among record actions,
  an action that neither links nor runs, a name of another shape) refuses the page when it registers
  (`Pages::add()` compiles each placement once). A page's table selects no rows: it has no bulk actions.
- **`$this` is the live page.** Actions are built by the live page on each request, so their closures read and set
  its state, call its methods and `redirectRoute()` from it.
- **Running one.** The browser sends `mountAction($name, $arguments, $context)` with the placement, the table and the
  record key only. The server checks the page's guard (`GuardsPage`), finds the action again in the page's own list
  (a forged name, a link's name: 404), finds the record (`findListRecord()`: the page's `getEloquentQuery()` by key,
  or the `records()` array), checks `authorize()`, `visible()`, `hidden()` and `disabled()` (403), then opens the
  modal (a confirmation, a form, steps) or runs it. The closure gets the record, the form's data, the user and the
  list's context by name or type. It may return a text (a success toast) or a `RedirectResponse` (followed with
  `wire:navigate`), or throw `ProtectedActionException`/`ValidationException` (a danger toast, or the form's field
  errors). The table is read again after it (`forgetList()`).
- **A page with a form and an action with a form** live side by side: the action's form binds to
  `mountedActionsData.<i>` and is validated on its own; cancelling it leaves the page form's state, errors and
  unsaved edits as they were.
- **A record that is gone** (a row deleted, a theme folder removed, by someone else since the table was drawn) runs
  nothing: a danger toast "This record no longer exists." (`hata::common.actions.record_gone`) and the table read
  again, never an error page. This holds for every list (users, content, resources, pages).
- **Cost.** Compiling is code only, once per request and placement. Drawing evaluates each action's closures once
  per row (keep them free of queries; use the row's own data). Running one: the record lookup (one query, or one
  `records()` call) and what the closure does.

## The generator: `hata:page`

`php artisan hata:page {name}` (`Hata\Console\Commands\MakePage` over `Hata\Support\Pages\PageGenerator`) writes:

- `app/Hata/Pages/<Name>Page.php` (namespace `App\Hata\Pages`). It starts as a table of the site's user model (read
  from the config when the command runs) with the columns `name`, `email` and `created_at`, drawn by the default view,
  so it looks like a resource's list at once. Replace the model, the columns and the query, or override `render()`;
- the class in `config/hata.php` → `pages` (the file is published first when the site has none);
- `lang/<locale>/hata_pages.php` (the label and a label per column) and `hata_permissions.php` (the group and its
  `view`) for every interface language, in English, to be translated.

It refuses on a cached config, rolls everything back when a step fails, prints the lines to add by hand for a file of
another shape, and ends by naming `php artisan hata:permissions-sync`.

## Cost per request

Every page listed in the config or added by a module is instantiated once a request, when the registry is built
(every request: the registry is built while the application boots), to read its declaration and compile its
`table()`, `filters()` and `recordActions()` into the list registries.
Code only: no query; `form()` is not read there. A page's own queries
are its own. Hata's own two pages (Themes and Maintenance) cost about 0.12 ms together (measured with `hrtime` over 500
builds on PHP 8.5: Themes 0.085 ms, Maintenance 0.03 ms), so they are built eagerly like a site's.

- **Every Livewire call** of any component passes `BrowserCalls::guard()` (Browser calls, above): one array lookup by
  the component's class; the refused methods of a class's bases are read by reflection once per class and process.

- **A page without a form**: nothing more. `data` is an empty array in its state; `form()` returns `[]`, read once on
  each of its requests (code only).
- **A page with a form**: building it is code only. A render adds one query for the files of all the pickers
  (`MediaLookup`) when they hold any, one for the images in rich text when there are any, nothing else; a `Select`'s
  options cost whatever `form()` reads. A save: `getState()` adds one query per media value that holds files
  (`MediaSelection`), nothing else from Hata; `recordMediaUsages()` two queries per media field (`MediaUsage::sync()`:
  the stale usages deleted, the kept ones read) and one insert per new file.
  No `wire:model.live`: typing sends no request.

## Tests

`tests/Feature/Pages/PagesTest.php`, `PageFormTest.php`, `ArrayRecordsTest.php`, `PageTabsTest.php` (tabs over a
query's table and an array's, a module's change, the refused count on an array) and `MakePageTest.php`, with the
fixtures `tests/fixtures/Pages/ArrayReportPage.php` (a table of an array, its `ArrayReportRecord` with casts; added by
its test, not listed in the suite), `ReportsPage.php`, `CompanyPage.php` (a form with a field of each kind, a side column, a repeater
and placeholders) and `OwnViewFormPage.php` (a form in a view of its own), listed in the suite's `hata.pages`, their
labels in `workbench/lang/{en,uk}/hata_pages.php` and `hata_permissions.php`, and the views in
`tests/fixtures/views/pages`. `tests/Feature/Tables/TableViewTest.php` draws `{{ $this->table }}` in a view of its
own (`OwnViewTablePage.php`, added by its test) and checks `recordClasses()` on a page and a resource.
`tests/Feature/Tables/ContentGridTest.php` (with `tests/fixtures/Pages/GridPage.php`) draws the card grid of a page and
of a resource (layout, sort select, selection, trash, chips, refusals), `tests/Unit/Tables/ContentGridTest.php` the
grid's classes and refusals, `tests/Feature/Tables/ImageColumnTest.php` the image column's addresses and options.
`tests/Feature/Pages/ClustersTest.php` (fixtures `tests/fixtures/Pages/Clusters/{ReportsCluster,SalesReportPage,StockReportPage}.php`,
added by a module provider of a second application, the fixture `ReportsPage` removed to free the key `reports`) checks
the clusters' routes, redirect, refusals and lock; `ClusterNavigationTest.php` the menu entry, the tab bar (hidden
tabs, one tab, `Start`), the width, the cost and two pages at one address, and
`tests/Feature/Console/MakeClusterTest.php` `hata:cluster` and `hata:page --cluster`.
`tests/Feature/Pages/PageCallsTest.php` checks the browser calls (the base's API refused, its actions and a page's own
`save()` allowed), `tests/Feature/Tables/ForgedKeyTest.php` a forged text key on an integer list (run it on
PostgreSQL too), and `RecordActionsTest.php` a closure of an abstract base page (`BaseToolPage.php`, `ToolPage.php`).
`tests/AdminPath` serves a page under a custom admin path. A test compares the page
header with the resource list's, element by element.
