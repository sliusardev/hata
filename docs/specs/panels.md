# Panels

> The admin address is `config('hata.panel.path')` (env `HATA_PANEL_PATH`, default `admin`); `/admin` in this spec
> stands for it. The admin's route names stay `admin.*`.

A **panel** is an admin-like area of the site: its own address, its own access rule, its own brand, colours and
navigation, and its own set of resources, pages, menu, topbar, dashboard widgets and assets. The admin is the first
panel; a site may declare more (a partners' area, a clients' area, later a panel per company). It is Filament's
panels, in Filament's shape and names (decision 107). Hata prescribes nothing about who a panel is for: the site's
developer decides what it shows and to whom.

## Declaring a panel

```bash
php artisan hata:panel Partners
```

The command writes `app/Hata/Panels/PartnersPanelProvider.php` and lists it in `config/hata.php` → `panels`
(adding the section, the admin first, to a config file without one; when the file cannot be edited it prints the
lines to add and fails). It refuses an existing file, a taken or reserved id, and a cached config. Since v0.32.0 it also
writes the panel's own CSS, `resources/css/panels/<id>.css`, and adds it to `vite.config.js` ("A panel's own look"
below).

```php
namespace App\Hata\Panels;

use Hata\Contracts\HataUser;
use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;

class PartnersPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('partners')
            ->path('partners')
            ->brandName('Partners')           // null → the site's name
            ->brandLogo(null)                 // null → the site's logo
            ->colors(['accent' => 'emerald']) // null → the site's colour scheme
            ->topNavigation()                 // a bar on top instead of the sidebar
            ->maxContentWidth('7xl')
            ->contentAlignment('center')
            ->viteTheme('resources/css/panels/partners.css') // the panel's own CSS, built by the site's Vite
            ->font('Inter')                   // null → Hata's font
            ->favicon(asset('partners.svg'))  // null → Hata's favicons
            ->darkMode(false)                 // always light; true by default
            ->databaseNotifications()         // the bell; off by default
            ->databaseNotificationsPolling('30s') // opt-in; by default the bell never polls
            ->resources([OrderResource::class])
            ->pages([ReportsPage::class])
            ->widgets([...])
            ->plugins([ShopPlugin::make()])   // packages switched on here (below)
            ->middleware([...])               // extra route middleware, before `auth`
            ->authMiddleware([...]);          // after `auth`
    }

    public function canAccess(HataUser $user): bool
    {
        return $user->can('partners.access');
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->add(...);             // this panel's own menu, topbar and assets
    }
}
```

- `config('hata.panels')` lists the providers in order. The first entry is `Hata\Panels\AdminPanelProvider` (id
  `admin`); a site may replace it with its subclass. A `PanelProvider` is not a Laravel service provider.
- `canAccess()` defaults to every signed-in user; the admin's is `admin.access`. It is asked through the gate
  `hata.panel` (`Gate::allows('hata.panel', $panel)`), so a super-admin enters every panel (`Gate::before`). A
  panel's resources and pages still check their own permissions (`can()`, `permission()`).
- `boot()` runs once per application instance (a process, or an Octane worker), the first time a request uses the
  panel, never for a panel no request has used: the place for this panel's menu groups and items
  (`$panel->menu()->group(...)->add(...)`), topbar items and assets, with the admin's API. Module and site code adds
  to a panel there, not through `Hata::panel('x')->menu()` in a service provider, which boots that panel on every
  request. A `Panels::booting()` callback registered after a panel booted runs at once for it.
- A panel's resources and pages get their menu items as in the admin (icon, group, order from the class). A
  group the panel did not declare takes the admin menu's declaration of that key, else is created implicitly
  (label from the key, after the declared groups, not collapsible), as Filament does; the admin keeps its strict
  check of undeclared groups. Each panel's menu, topbar, dashboard and assets are its own.
- The bell (`databaseNotifications(bool $condition = true)`, `databaseNotificationsPolling(?string $interval =
  '30s')`, read by `hasDatabaseNotifications()` and `getDatabaseNotificationsPollingInterval()`; Filament's names): the
  signed-in user's database notifications in the top bar and the mobile header of the `app/sidebar` and `app/header`
  layouts, with an unread badge and a flyout ([notifications](notifications.md)). Off by default; the admin
  (`AdminPanelProvider`) has it on. No polling by default (owner 2026-12-18): the count is read when a page loads;
  `databaseNotificationsPolling('30s')` turns polling on (the method's own default is `30s`, the panel's is null). A
  panel without the bell pays nothing: no query, no component, no `wire:poll`. The interval is a `wire:poll` one
  (`30s`, `5000ms`), anything else refused; null polls never.
- `resources()`, `pages()` and `widgets()` **add** to what was listed before and drop a repeat, as Filament's do, so a
  subclass or a plugin never removes another's.
- Reserved for later, and refused now with "not supported yet": `login()`, `authGuard()`, `tenant()`.

### Validation (while routes register)

Exactly one panel has the id `admin`, and its provider is an `AdminPanelProvider`; its path is
`hata.panel.path` (a subclass may not move it: set `HATA_PANEL_PATH`). Ids are unique, match
`[a-z0-9]+(-[a-z0-9]+)*`, and are none of `Panels::RESERVED_IDS` (`account`, `home`, `dashboard`, `login`, `payments`, …).
Paths are unique, one segment, not a content language code or prefix variant, not the first segment of another
route. A refusal names the panel and the path. The admin's path is resolved where Hata's own admin routes load
(`routes/admin.php`, before the site's routes), as before panels, and not again here, so a site route under it
(`/admin/export`) still boots. `hata:panel` asks `PanelPath::resolve()` before it writes anything.

## Plugins (v0.34.0)

A package shows its screens in a panel through a class that implements `Hata\Panels\Plugin` (Filament's `Plugin`), and
a site switches it on with one line: `->plugins([ShopPlugin::make()])`. A package installed but not listed shows nothing
in any panel.

| Method of `Plugin` | When it runs | What belongs there |
|---|---|---|
| `getId(): string` | | `shop`: lowercase letters, digits and hyphens, unique in the panel |
| `register(Panel $panel)` | at once, inside `plugin()`, once per application instance | `resources()`, `pages()`, `widgets()`. Configuration only: routes do not exist yet |
| `boot(Panel $panel)` | once, the first time a request uses the panel, after the panel's widgets, theme and Hata's own entries, before the provider's `boot()` | menu groups and items, topbar items, assets |

- On `Panel`: `plugin()`, `plugins()`, `getPlugins()` (by id), `hasPlugin($id)`, `getPlugin($id)` (an unknown id is refused,
  naming the ids the panel has).
- `id()` comes before `plugin()`: a panel without an id refuses a plugin (`LogicException`). A malformed id, and a
  second plugin with an id the panel has, are refused with the class names (`InvalidArgumentException`).
- `menu()`, `topbar()`, `dashboard()` and `assets()` in `register()` (or in a provider's `panel()`) are refused: they belong in
  `boot()`. So is a plugin given once the panels are built, from a provider's `boot()` or later (`LogicException`).
- The same plugin in two panels is two objects, each with its own settings.
- `hata:admin` lists the plugins of each panel that has any.
- What the whole site has (config, migrations, translations, public routes, permissions, setting keys) is loaded by the
  package's own service provider, not by the plugin.
- **What a package uses besides the plugin**, each proved by the test package in `workbench/packages/reviews`:

  | Need | How |
  |---|---|
  | Labels of its resources, pages and their permissions | `translationPrefix()` returns `'hata-shop::'` ([resources](resources.md), "Labels") |
  | Giving roles the new permissions | the resources and pages register them; the site runs `hata:permissions-sync` after an install or an update |
  | A settings page | `SiteSettings::define()` in the service provider, a `SettingsPage` in the plugin's `pages()`. It opens in each panel that lists the plugin, for who has its permission (`settings.edit` by default), and changes the whole site's settings: a plugin meant for other panels too leaves the page out there (`$panel->isAdmin()`) |
  | Letters, the bell, message channels | `Notification`, `Hata::channels()` in the service provider |
  | Public pages of its resources | a resource's public address ([resources](resources.md)); a theme draws them as `theme::resources.<key>.show` |
  | Views of its own public routes that a theme may replace | `view(theme_view('shop.cart', 'hata-shop::cart'), $data)`, the routes inside `Route::localized()`: without a theme, or without `shop/cart.blade.php` in it, the package's own is drawn. Not `view()->first(['theme::…'])`: a theme is put in use only when Hata asks for one |

- Cost: none without plugins; public pages boot no panel, so they never run a plugin's `boot()`.

## A panel's own look (v0.32.0)

A panel can look like a product of its own (Filament's names; decision 124). Each method costs nothing on a panel that
does not call it, and the admin may call them too (a site's subclass of `AdminPanelProvider`). The head
(`partials/head`) reads them from the panel whose chrome is drawn: the current panel, else the admin (sign-in pages, a
user with no panel).

| Method | What it does |
|---|---|
| `viteTheme(string\|array $entries, ?string $buildDirectory = 'build')` | the site's Vite entries for the panel, printed in its head after Hata's CSS. Added to the panel's assets when it boots (`Panels::boot()`), so an entry not built yet is left out with a log warning, as any admin asset (`AdminAssets`, [widgets](widgets.md), "Your own classes in the admin"). `getViteTheme()` |
| `font(?string $family, ?string $url = null)` | the panel's sans font: Bunny Fonts' stylesheet of the family (400, 500, 600, with a `preconnect`), or the stylesheet at `$url` (self-hosted). Prints the link and `:root { --font-sans: '<family>', … }`, and skips Hata's own font preload (`@hataFonts`) on that panel. A family other than letters, digits, spaces, dots, hyphens and underscores is refused (`InvalidArgumentException`). A font the site builds itself goes in the panel's CSS instead. `getFontFamily()`, `getFontUrl()`, `hasBunnyFont()` |
| `favicon(?string $url)` | one `<link rel="icon">` instead of Hata's three favicon links. `getFavicon()` |
| `darkMode(bool $condition = true)` | `false`: the panel's own pages are always light: `<html data-hata-light>` instead of `class="dark"`, and the user's stored appearance is neither applied nor cleared there (a small script, printed only when some panel is light-only, keeps Flux's appearance off such pages, also after `wire:navigate`). The account pages, drawn with the chrome of the user's first panel, always follow the user's own choice, so a user of a light-only panel can still pick Dark there. `hasDarkMode()`, `CurrentPanel::isLightOnly()`, `Panels::hasLightOnlyPanel()` |

**The panel's CSS.** `hata:panel Name`, when it creates a panel, also:

1. writes `resources/css/panels/<id>.css` from `stubs/panel-css.stub`: the admin CSS recipe (Tailwind's theme and
   Hata's tokens as references, the utilities in the components layer, `source(none)`, [widgets](widgets.md), "Your
   own classes in the admin") with `@source` lines from that folder (`../../../app/Hata`, `../../views/hata`,
   `../../views/vendor/hata`); plain rules below it change the look (`:root { --color-accent: #0f766e; }`). An
   existing file is the site's own and is never overwritten;
2. adds `'resources/css/panels/<id>.css'` to the `input` list of the one `laravel({ input: [...] })` call in
   `vite.config.js` (`HostFiles::addViteInput()`, the admin CSS's edit generalized; a config it cannot read safely is
   left alone and the line to add is printed);
3. writes `->viteTheme('resources/css/panels/<id>.css')` in the provider (`stubs/panel-provider.stub`);
4. reports both files and reminds to run `npm run build`.

**A panel made before v0.32.0** gets it by hand: copy `stubs/panel-css.stub` to `resources/css/panels/<id>.css`, add
that path to the Vite input list, add `->viteTheme('resources/css/panels/<id>.css')` to the provider's `panel()`, and
run `npm run build`.

## Definitions are global, appearances are per panel

`Resources` and `Pages` stay single registries of definitions: a resource's key, permissions, public pages,
search index, trash and translations are known to every request (the public site, a job, the roles matrix),
whatever the panel. A panel lists where definitions *appear*: `->resources([...])` and `->pages([...])` register a
class that is not registered yet and add the panel to its appearances. `config('hata.resources')`,
`config('hata.pages')`, `Hata::resources()->register()` and `Hata::pages()->add()` mean the admin.

- One class in two panels is one definition (one key, one set of permissions) with two appearances.
- Keys are unique site-wide; two classes under one key are refused, and so is one class twice for one panel. A
  page of another panel keyed like an admin section (`media`) is refused: a page's key is the same in every panel.
- `Resources::in($panelId)`, `Resources::panelsOf($resource)`, `Pages::in($panelId)`, `Pages::panelsOf($key)`.
- Hata's own sections (content, blocks, media, themes, maintenance, site settings, users, roles, Hata's dashboard
  widgets) appear in the admin only.
- Pages of a cluster with its own path (the Account cluster at `/settings`) belong to no panel.

## Routes and names

Each panel is one route group: prefix its path, middleware `web`, the panel's `middleware()`, `auth`, `verified`,
`ServePanel:<id>`, the panel's `authMiddleware()`; every route carries the default `panel` = its id. Hata's own
admin routes (`routes/admin.php`: content, blocks, media, themes, maintenance) get the admin panel's
`middleware()` and `authMiddleware()` too, in the same order, once the panels are built
(`PanelRoutes::applyAdminMiddleware()`); with none declared they stay as they were.

| | Admin | Another panel |
|---|---|---|
| Dashboard | `/admin`, `admin.dashboard` | `/<path>`, `<id>.dashboard` |
| Page | `/admin/<key>`, `admin.pages.<key>` | `/<path>/<key>`, `<id>.pages.<key>` |
| Cluster | `/admin/<key>`, `admin.clusters.<key>` | `/<path>/<key>`, `<id>.clusters.<key>` |
| Resource | `/admin/resources/<key>…`, `admin.resources.index\|create\|edit` | `/<path>/<key>…`, `<id>.resources.index\|create\|edit` |
| Replaced resource page | `admin.resources.pages.<key>.<page>` | `<id>.resources.pages.<key>.<page>` |

**The dashboard is a page per panel** (v0.27.0, [widgets](widgets.md)): `PanelRoutes::registerDashboard()` serves at
every panel's root, the admin's included, the `Hata\Pages\Dashboard` class `Pages::dashboardFor($panelId)` names
(a full-page Livewire route with its `routeMiddleware()`), named `<id>.dashboard`. A panel replaces its own by listing
a `Dashboard` subclass that keeps the key `dashboard` among its pages (`config/hata.php` → `pages` for the admin,
`->pages([...])` for another); one panel's replacement never touches another's, and a panel without one serves
Hata's. The page lists the current panel's widgets (`Hata::dashboard()` for the admin, `->widgets([...])` or
`Hata::panel('<id>')->dashboard()` for another), so one class serves each panel with its own widgets. Dashboards are
not entries of `Pages` (`find('dashboard')` is null; `remove()`/`modify()` of it are refused).

Core resources (`admin.users.*`, `admin.roles.*`) are in the admin only. In another panel a page key equal to a
resource key is refused. Clusters with their own path stay outside every panel.

A resource or page only in panel B has no route in the admin, no item in its menu, and its Livewire components
answer 404 when replayed from another panel.

## Current panel

`Hata\Panels\CurrentPanel` (scoped) holds the panel of the request: set by `ServePanel` on a panel route, and on
a Livewire request by `InteractsWithPanel` (a locked `panelId`, re-checking `hata.panel` on every request; an id
that no longer exists answers 404). Null on the public site, the sign-in pages, `/settings` and in jobs.
`Hata::currentPanel()`, `Hata::panel($id)`, `Hata::panels()`.

## Addresses (seam 2)

Every panel address is built by `Panel::route($name, $parameters)`: `Resource::getUrl()`, `PageEntry::url()`,
the cluster redirect and navigation, a page form's address, and a menu item whose route is a panel's
(`<id>.*`). `Resource::getUrl($name, $parameters, ?Panel $panel)` and the page and cluster addresses use the
current panel when the resource appears in it, else the first panel (config order) it appears in; `panel:` picks
one. A form's relation links (a `BelongsToSelect`'s empty hint, a related list's rows and Add) stay in the form's
panel, and are left out when that panel does not list the related resource. Hata's admin-only sections may name
`admin.*` directly.

## Record queries (seam 1)

Every record the engine reaches (lists, edit, delete, bulk and trash actions, relation options, translations,
link targets) goes through `Resource::recordQuery()` / `Page::recordQuery()`: `getEloquentQuery()`, then
`Panel::scopeRecordQuery()`, a no-op in this release. Release B (tenancy) adds the tenant scope there.
Not yet through the seam, to cover with tenancy: `CheckboxList` relationship options, the relation filter's
options (`src/Tables/Filters/Filter.php`) and `ResourceForm`'s `unique` rule.

## Seam 3

Hata ships no tenancy tables or columns; release B's generator will write them in the site.

## Layout

One layout for every panel (`hata::layouts.app`), drawn from the chrome panel: the current panel, else (on
`/settings`) the first panel the user may enter, else none. Its menu, topbar, assets, brand name and logo (the
site's when unset; the admin keeps `app.name`), the logo's link (the panel's dashboard), colours (the site's
scheme when unset), sidebar or top navigation, content width and alignment (between a page's own and
`hata.panel.*`), and its look (`viteTheme()`, `font()`, `favicon()`, `darkMode()`, above; `darkMode(false)` only on
the panel's own pages). No panel: the site's brand, no menu. Nothing is remembered between requests.

## Sign-in and landing

One sign-in (Fortify) for every panel. `/dashboard` (Fortify's `home`) sends a user to the first panel, in config
order, they may enter, else to the address `Hata::homeUsing(fn (HataUser $user, Request $request): ?string => …)` gives (a provider's
`boot()`; a shop's buyer goes to their orders), else to the account profile. A guest opening a panel address is sent to the sign-in and
back.

## Per-request cost

Every provider's `panel()` runs once per application instance (a code-only builder call), so definitions are
known everywhere. A panel's menu items, topbar, widgets and `boot()` run only for a panel the request uses. A site
with only the admin runs no query and builds no view for panels. A cached route list runs no route registration.
