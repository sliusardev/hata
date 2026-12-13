# Panels (release A) — design

Date: 2026-12-13. Target: v0.19.0. Branch: `panels`.

## Intent

A site built on Hata may want more than one admin-like area: a panel for clients, for partners, for a
department, and later a panel per company (multi-tenancy). Filament solves this with panels; Hata should offer
the same capability, in Filament's shape and names. The owner does not need a second panel now: the point is
that a developer who builds on Hata *can* declare one, and decides alone what it shows and to whom. Hata
prescribes nothing for self-registered users.

## Goals

- A **panel** is a class declared in code and listed in `config/hata.php`: its id, path, access rule, brand,
  colours, navigation layout, and its own set of resources, pages, menu, topbar, dashboard widgets and assets.
- **The admin is the first panel** (`Hata\Panels\AdminPanelProvider`), as `AdminPanelProvider` is in Filament.
  A site may subclass it and point the config at its class.
- A site with only the admin notices nothing: same `/admin` (`hata.panel.path`), same `admin.*` route names,
  same `Hata::menu()`, `Hata::resources()`, `Hata::pages()` … (they keep meaning "the admin's").
- One shared sign-in (Fortify). After sign-in a user lands in the first panel they may enter.
- **Seams for tenancy (release B)**, so `->tenant()` can be added later without reworking release A:
  1. every record query of a resource or page passes one point where the panel may add a scope;
  2. every panel address is built through the panel (so `{tenant}` is added in one place);
  3. Hata ships no tenancy tables.
- **Room for a panel's own sign-in later** (`->login()`, `->authGuard()`), without breaking the API.

## Non-goals

- Nothing for self-registered users: no "cabinet", no `ownedBy()`, no automatic records-of-the-owner scope.
  (A developer narrows records with `getEloquentQuery()` and `can()` as today.)
- Hata's built-in sections (content, blocks, media, themes, maintenance, site settings, users, roles, the admin
  dashboard's Hata widgets) stay in the admin panel only. They keep their direct `admin.*` route names; they
  are not made panel-aware in this release.
- Per-panel sign-in pages, per-panel guards, per-panel registration, email verification per panel.
- Tenancy itself (release B).
- Subdomain or domain panels.
- A per-panel theme CSS build (a panel can add its own assets; one Hata stylesheet serves every panel).

## Anti-goals

- A per-request cost for panels a request is not in: a request to the admin must not build the other panels'
  registries; a site without extra panels must not run a single extra query.
- A second code path for "admin" versus "other panels" in the engine (resources, pages, clusters, menu,
  layout): one path, the admin being an ordinary panel with Hata's sections added to it.
- Records leaking between panels: a resource registered only in panel A must have no route in panel B.

## Constraints

- Filament's names wherever the meaning is the same (decision 94, memory "Filament-like names", "borrow
  Filament solutions").
- Breaking changes are allowed (no real site yet): no shims, no aliases.
- Route cache must keep working: everything about routes is read while routes register; a cached route list
  runs none of it.
- Livewire update requests (`/livewire/update`) carry no route middleware: a component must know its panel by
  itself (as resource pages already carry `#[Locked] $resourceKey`).
- Each change updates its spec; a new spec `docs/specs/panels.md` is linked from CLAUDE.md; a new decision 107.

## Approaches considered

- **A. Each panel owns its registries (Filament's way) — chosen.** A `Panel` object holds its own resources,
  pages, menu, topbar, dashboard and assets; the current panel is set by its routes; the engine reads the
  current panel. Biggest refactor of the engine, but one clean path, and tenancy is an option on the panel.
- B. Global registries, entries tagged with a panel id. Less refactoring, but every menu/list/dashboard filters,
  an untagged entry's panel is ambiguous, Filament does not do it, tenancy fits badly. Rejected.
- C. Extend clusters with their own path (`Cluster::path()`, exists). Cheapest, but a cluster is a group of
  pages: no resources, menu, dashboard, brand. Dead end for tenancy. Rejected.

Owner picked A and a shared sign-in with room for per-panel sign-in later (2026-12-13).

## Design

### The panel class (site-facing API)

Filament's shape: a provider class with one method returning a configured `Panel`.

```php
namespace App\Hata\Panels;

use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;

class PartnerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('partners')
            ->path('partners')
            ->brandName('Partners')          // null → the site name
            ->brandLogo(...)                 // null → the site logo
            ->colors(['accent' => 'emerald']) // null → the site's colour scheme
            ->topNavigation()
            ->maxContentWidth('7xl')
            ->resources([OrderResource::class])
            ->pages([ReportsPage::class])
            ->widgets([...])
            ->middleware([...])              // extra route middleware for the panel's routes
            ->authMiddleware([...]);         // after `auth`
    }

    public function canAccess(HataUser $user): bool   // Filament's canAccessPanel(), on the provider
    {
        return $user->hasRole('partner');
    }
}
```

- `config/hata.php` → `'panels' => [Hata\Panels\AdminPanelProvider::class]`, the installer writes it; a site
  adds its classes, or replaces the first with its subclass. `PanelProvider` is not a Laravel service provider
  (Hata's convention: classes listed in config, as resources and pages).
- `PanelProvider::boot(Panel $panel)` (optional): where a site adds menu items, topbar items, assets to *this*
  panel with the same registry API as today.
- **Defaults:** `canAccess()` → any signed-in user (the panel's resources and pages still check their own
  permissions through `can()`); the admin's → `admin.access`. Brand, logo and colours → the site's (site
  settings). Content width/alignment/card width → the site's `hata.panel.*` values.
- **The admin panel** (`AdminPanelProvider`): id `admin`, path `hata.panel.path` (validated as today),
  resources/pages from `config('hata.resources')` / `config('hata.pages')` plus Hata's own (users, roles, the
  settings cluster, themes, maintenance…), and in `boot()` the menu, topbar and dashboard Hata registers
  today in `HataServiceProvider`. `Hata::menu()`, `topbar()`, `dashboard()`, `pages()`, `resources()`,
  `assets()` return the admin panel's registries. `Hata::panel(string $id): Panel` reaches another;
  `Hata::currentPanel(): ?Panel`.
- Reserved for later, declared now so they fail loudly rather than silently: `->login()`, `->authGuard()`,
  `->tenant()` throw "not supported yet" (so a site cannot believe it has them).
- Generator `hata:panel <Name>` writes `app/Hata/Panels/<Name>PanelProvider.php` and adds it to
  `config/hata.php` → `panels` (a host file changed by a `hata:` generator, as `hata:content-type` does).

### Registry and lifecycle

- **Definitions are global, appearances are per panel** (*my call*, after the builder check). `Resources` and
  `Pages` stay single global registries of definitions: a resource's key, permissions (`PermissionRegistry`),
  public address and public pages (decision 100: `ContentRouter`, sitemap, `ViewOnSite`), `forModel()`, the
  search index, trash/publishing/translation entries — everything a public request, a job or the roles
  matrix reads, with no current panel and without building any panel. A panel holds only *which* registered
  resources and pages appear in it (its routes, its menu items, its dashboard). A resource or page listed by
  a panel but not registered globally is registered by it (so `->resources([...])` is enough for a site).
  Keys stay unique site-wide (two classes with one key are refused, as today); one class in two panels is one
  definition with two appearances, one set of permissions.
- `getUrl()` with no current panel (public site, `/settings`, jobs, theme menus): the first panel, in config
  order, in which the resource/page appears (the admin when it is there). `panel:` picks one explicitly.
- Per-panel registries are `AdminMenu`, `AdminTopbar`, `DashboardWidgets`, `AdminAssets` and the panel's list
  of appearances. They are plain objects created on demand per panel id, without calling the provider's
  `panel()`; `Hata::menu()` from a module's `boot()` creates the admin's menu object at once, exactly as the
  singleton is created today: no added cost, no change to registration order. The provider's `panel()` and
  `boot()` run when the panel's routes register (all panels, once; never with cached routes) and per request
  only for the current panel.
- **Engine features in every panel** (*my call*): translations (decision 99), trash, publishing, "view on
  site", relation fields, the media picker work in any panel through the panel's address builder. Links into
  admin-only places are shown only when the target exists in the current panel: the media picker's "open the
  library" link, a relation's link to a related resource the panel does not list, the "edit in admin" links.
- **Super-admin** (*my call*, by the convention "super-admin only in `Gate::before`"): `AuthorizePanel` asks a
  gate (`Gate::allows('hata.panel', $panel)`, defined as the provider's `canAccess()`), so `Gate::before` lets a
  super-admin into every panel, and the Livewire re-check uses the same gate.
- `Hata\Panels\Panels` (singleton): the list of panel providers from config, by id. Validates while routes
  register: unique ids, id `[a-z0-9-]+`, ids not clashing with other route-name prefixes (`account`,
  `home`, …), path rules generalised from `AdminPath` into `PanelPath` (one segment, not a language code or
  prefix variant, not a taken first segment, not another panel's path).
- A panel's `Panel` object and its registries (`Resources`, `Pages`, `AdminMenu`, `AdminTopbar`,
  `DashboardWidgets`, `AdminAssets`) are built **lazily**, on first use: while routes register (all panels,
  once; not at all with cached routes) and per request only for the current panel (and the admin's when
  `Hata::menu()` etc. are called, which happens in providers' `boot()`; keep those registrations cheap
  closures as today).
- Targeted registries (`Hata::columns()`, `filters()`, `rowActions()`, `bulkActions()`, `formCards()`) stay
  global: they target resource/page classes, wherever the class is registered.
- **One resource or page class in several panels is allowed** (as in Filament): each panel gets its own entry
  and routes; the instance is per panel. `Resource::getUrl()` uses the current panel unless `panel:` is given.
- `Hata\Panels\CurrentPanel` (scoped instance, reset per request like the other scoped instances): set by a
  route middleware `SetCurrentPanel:<id>` on every panel route group, and by the panel component hook on
  Livewire requests (below). Null outside panels (public site, `/settings`, sign-in).

### Routes

- Each panel registers one route group: prefix = its path, middleware = `web`, the panel's `middleware()`,
  `auth`, `verified`, `SetCurrentPanel:<id>`, `AuthorizePanel` (calls `canAccess()`; the admin's keeps
  `can:admin.access`), the panel's `authMiddleware()`.
- Route names: `<id>.*` — the admin keeps `admin.*` exactly as now. Inside a panel: `<id>.dashboard`,
  `<id>.pages.<key>`, `<id>.clusters.<key>`, `<id>.resources.index|create|edit` (generic, `{resource}`
  pattern) and `<id>.resources.pages.<key>.<page>` (replaced pages). Core resources stay admin-only
  (`admin.users.*`, `admin.roles.*`).
- Addresses: the admin keeps `<admin>/resources/<key>`. Other panels put resources at `<path>/<key>` (they
  have no built-in sections to collide with; prettier for a client-facing panel). *My call; see open points.*
- Everything moves out of `routes/admin.php`'s `booted()` block into a `PanelRoutes` registrar run per panel
  (same checks: taken first segments, duplicate addresses, replaced pages before generic routes). Hata's
  built-in admin routes stay in `routes/admin.php`, unchanged.
- Clusters with their own path (`Cluster::path()`, e.g. the Account cluster at `/settings`) stay outside all
  panels, as now.

### Seam 1 — one record query point

`Resource::getEloquentQuery()` and `Page::getEloquentQuery()` stay the site's override point. Every place the
engine fetches records (list, edit, delete, bulk, relation options, `exists`/`unique` through `scopeFor`) goes
through one final method, `Resource::recordQuery()` / `Page::recordQuery()`, which calls
`getEloquentQuery()` and then `$panel->scopeRecordQuery($query, $this)` — a no-op in release A. The builder
audits that no engine path calls `getEloquentQuery()` or `newModel()->newQuery()` directly for records.

### Seam 2 — panel addresses only through the panel

`Panel::route(string $name, array $parameters = []): string` builds every panel address (`route("{$id}.{$name}",
…)`); `Resource::getUrl()`, `Page::getUrl()`, cluster redirects, menu items of resources/pages, the brand link,
breadcrumbs and the layout use it. In release B it adds the tenant parameter in this one method. Hata's
built-in admin sections may keep `route('admin.…')` (they never live in another panel).

### Seam 3

No tenancy tables or columns in Hata; nothing to build now, recorded in the spec.

### Livewire requests

A panel's components (resource list/form pages, `Hata\Pages\Page`, cluster pages, dashboard) get a
`#[Locked] public string $panelId` set from the route default `panel` at mount (the route group passes
`->defaults('panel', $id)`), and a shared trait (`InteractsWithPanel`) with a `boot()` hook that, on every
request, re-checks `canAccess()` for the current user and sets `CurrentPanel`. Hata's built-in admin
components that are not engine components stay admin-only and need nothing.

### Layout

One layout (`hata::layouts.app`) for every panel. It reads `CurrentPanel`: menu, topbar, brand name/logo and
its link (the panel's dashboard), colours (CSS variables, decision 40, from the panel or the site's scheme),
sidebar vs top navigation (`header` layout already exists), content width. The user menu (profile, sign out)
is the same in every panel; it links to the Account cluster at `/settings`.

**The account pages (`/settings`) stay shared and outside every panel** (owner 2026-12-13): open to every
signed-in user, panel or not (a registered user with no panel still manages their password, 2FA, language).
Around them the layout draws the brand and menu of **the first panel, in config order, the user may enter**
(the admin for an admin); no panel at all → the site's brand and no menu. Nothing is remembered (no session
state); the cost is the `canAccess()` checks, code only. A panel's own profile page (Filament's
`->profile()`) is reserved for later, with a panel's own sign-in.

### Sign-in and the landing redirect

- Fortify's `home` stays `/dashboard` (decision 12). The `dashboard` route sends the user to the first panel,
  in config order, whose `canAccess()` allows them, else to the account profile (as today for non-admins).
- One sign-in for all panels. A guest opening any panel URL is sent to the shared sign-in and back
  (Laravel's intended URL).
- Room for later: `Panel::login()` / `authGuard()` reserved (throw now). With them, a panel would register its
  own sign-in routes and guard; nothing in release A assumes a single guard beyond `auth` without a guard name
  in the panel group (the group will read `$panel->getAuthGuard()` → `null` = default).

### Config

- `hata.panels` (new): list of panel provider classes.
- `hata.panel.*` keeps the admin's path, interface languages, registration, timezone, colours, logo, widths:
  the site-wide values and the admin's. *My call to keep the key name `panel`; see open points.*

### Testing

- Workbench gets a second panel (`workbench/app/Hata/Panels/TestPanelProvider.php`) used by a `Panels` test
  folder: routes and names, access (`canAccess` false → 403, guest → sign-in), a resource only in panel B has
  no admin route and vice versa, one resource in two panels, menu/topbar isolation, `CurrentPanel` on
  Livewire updates (locked `panelId`, access re-checked), landing redirect order, path/id validation, lazy
  building (a request to the admin does not build panel B: assert by a counter on the provider), route cache.
- Existing suites stay green unchanged except where a name moves into the panel (the admin's names don't).

### Docs

New spec `docs/specs/panels.md`; updates to admin-extensions, resources, hata-pages, admin-menu, package
(install, `hata:panel`, config); decision 107 "Panels: the admin is the first panel, each panel owns its
registries, one shared sign-in"; CLAUDE.md index lines. Demo: a small second panel to see it working
(owner's browser pass).

## Left to the builder

- Exact class layout under `src/Panels`, how `Panel` holds its registries, the lazy-build mechanism.
- How `HataServiceProvider`'s menu/topbar/dashboard registrations move into `AdminPanelProvider::boot()`
  while `Hata::menu()` from modules keeps working regardless of provider order.
- The order of tasks (about 4): panel core + registries + routes; engine (resources/pages/clusters/menu/layout)
  reading the current panel + seams; landing redirect + generator + workbench panel + tests; docs + demo.

## Open points for the owner

Answered: the account pages show the first panel's brand and menu (above). Calls made by me, for the owner
to check: definitions global / appearances per panel; site-wide unique keys; `getUrl()` without a current
panel takes the first panel listing the resource; engine features work in every panel, links to admin-only
places hidden elsewhere; super-admin enters every panel through `Gate::before`; other panels put resources at
`<path>/<key>` (the admin keeps `<admin>/resources/<key>`); the config key `hata.panel` keeps its name.
