# Plugins: a package connects to a panel in one line

Date: 2026-12-22. Target: v0.34.0. Status: **released in v0.34.0**, the scope approved by the owner; "Call" marks the author's
decision, open to correction. Roadmap item 1.

## Intent

A Composer package can already add almost everything to Hata through its registries. What it lacks is one way to be
switched on: today a site would list the package's resources, pages and widgets in its panel by hand and repeat that
when the package grows. The shop is the first package that needs it.

**Goals**
- A site switches a package on with one line in its panel, and off by removing it.
- A plugin's resources, pages and widgets are added to the panel's own, never in place of them.
- Several panels may use a plugin, each with its own settings.
- Filament's names and behaviour, so a developer who knows Filament writes one without reading much.
- No plugin: no cost.

**Non-goals:** a store or a page that installs plugins (code comes through git); switching plugins on in the admin; a
generator of a package skeleton (`hata:plugin`), later once there are two packages to learn from; dependencies between
plugins (Composer has them).

**Anti-goals:** a second way to register what a registry already takes; a plugin that changes a panel it is not listed in.

## Approaches

1. **Filament's `Plugin` on the panel: chosen.** Explicit, per panel, known.
2. Everything in the package's service provider, found by itself. No line in the site, but no choice of a panel, no
   settings, and no way to switch it off short of removing the package.
3. A list in `config/hata.php`. A plugin's settings are objects and closures, which a cached config cannot hold.

## API

```php
namespace Hata\Panels;

interface Plugin
{
    public function getId(): string;               // 'shop': lowercase letters, digits and hyphens

    public function register(Panel $panel): void;  // while the panel is configured: resources, pages, widgets

    public function boot(Panel $panel): void;      // the first time a request uses the panel: menu, topbar, assets
}
```

On `Panel`: `plugin(Plugin $plugin)`, `plugins(array $plugins)`, `getPlugins()`, `hasPlugin(string $id)`, `getPlugin(string $id)`
(an unknown id is refused, naming the panel and the ids it has).

A site:

```php
final class AppPanelProvider extends AdminPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)->plugins([ShopPlugin::make()->withoutWidgets()]);
    }
}
```

A plugin:

```php
final class ShopPlugin implements Plugin
{
    public static function make(): static { return app(static::class); }

    public function getId(): string { return 'shop'; }

    public function register(Panel $panel): void
    {
        $panel->resources([OrderResource::class, ProductResource::class])
            ->pages([ShopSettingsPage::class])
            ->widgets([NewOrders::class]);
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->group('shop', 'hata-shop::admin.menu', order: 20);
    }
}
```

## Behaviour

- **Lists add up.** `Panel::resources()`, `pages()` and `widgets()` replace their list today. They will **append**, as
  Filament's do, and drop a class listed twice. Without this a site's own `->resources([...])` after `->plugins([...])` would
  silently remove the plugin's. It changes a public method before any real site exists; a test holds both orders.
- **`register()` runs at once**, inside `plugin()`, so `->id()` must come first: a panel without an id refuses a plugin and
  says why. It only configures: no query, no view, no address, because routes are not registered yet.
- **`boot()`** runs in `Panels::boot()` after the panel's widgets and theme and **before its provider's `boot()`**, so a site can
  change what a plugin added.
- **Two plugins with one id** on a panel are refused with both class names. The same plugin on two panels is two objects.
- **Split of duties in a package.** Its service provider (found by Laravel itself) loads what the whole site has: config,
  migrations, translations, views, public routes and sources, permissions (`PermissionRegistry::register()` with its own
  translation prefix), setting keys (`SiteSettings::define()`). The plugin holds only what a panel shows. A package that is
  installed but not listed shows nothing in the admin.
- `hata:admin` prints the plugins of each panel.

## What a package needs besides this

Checked while designing; the first task proves each with a small test package in `workbench/`.

| Need | Today |
|---|---|
| Labels of its resources, fields, columns, filters and relations | **Missing.** `hata_resources.<key>` (and `hata_pages.<key>`) is written into six classes (`Resource`, `ResourceForm`, `Column`, `Filter`, `RelationManager`, `HasRelationDialog`), so a package's words would have to live in the site's files. To add: `translationPrefix()` on a resource and a page, `hata_resources` and `hata_pages` by default, `hata-shop::resources` in a package; the site's own line still wins where it has one, so a site can rename a field of the package |
| Permission labels | `register($group, $actions, 'shop::permissions')`: ready |
| Giving roles the new permissions | `hata:permissions-sync` after an install or an update: say it in the guide |
| Its own settings page | `SiteSettings::define()` and `SettingsPage`: ready |
| Letters, bell, form channels | `Hata::channels()`, `Notification`: ready |
| Public pages | `Hata::publicSources()`, `PublicAddress`: ready |
| Views a theme may replace | the `theme::` chain for its resources; for its own pages the package calls the chain itself: write down how |

## Cost per request

No plugin: one empty array read per panel. With plugins: `register()` once per application instance, `boot()` once per request
that uses the panel. Public pages boot no panel, so they pay nothing. A test counts no query from either.

## Tasks

1. `Plugin`, the methods on `Panel`, appending lists, order of booting, refusals; tests on the admin and a second panel.
2. `translationPrefix()` for resources and pages. A test package in `workbench/` with a resource, a page, a widget, a menu group, permissions, a settings page and
   labels of its own; whatever it cannot do is added to Hata.
3. `hata:admin`; `docs/specs/panels.md`, a guide `website/src/content/docs/data/plugins.md`, the decision.
4. Final review, suites on three databases, v0.34.0.

## Done when

- A package listed in one line shows its screens in that panel and nowhere else, and the line removed, nothing of it.
- `->resources()` and `->plugins()` give the same panel in either order.
- The suite passes with config and routes cached.

## Open questions

None for the owner.

## Changes

- 2026-12-22: written.
- 2026-12-22: Task 1 built as designed. Added: a malformed plugin id is refused too, and `boot()` runs after Hata's own menu
  entries as well, so a plugin may change those.
- 2026-12-22: Task 2. The labels are not `hata-shop::resources` per class but one namespace, `translationPrefix()` returning
  `hata-shop::`: content types, which are resources too, already had this method with this meaning. It also names the
  permissions, which a resource registers itself, so a package lists them nowhere (the "Permission labels: ready" row was
  wrong: they were always read from the site's file).
- 2026-12-22: a site renames a package's line in `lang/vendor/<package>`, Laravel's own way, not in its `hata_resources.php`:
  no second lookup for each label, and it is how Hata's own lines are changed already.
- 2026-12-22: the test package is `workbench/packages/reviews`. A second test application now joins the test's
  transaction (`joinTestTransaction()`), so a module's test may save.
- 2026-12-22: added `theme_view()`: a theme is put in use only when Hata asks for one, so a package's own route that named
  `theme::…` itself would have drawn its own view with no word why.
- 2026-12-22, the final review: a menu asked for in `register()` built the panels again without end, and a plugin given
  after they were built was half registered in silence; both are refused now with the reason. A package's settings page
  opens in any panel that lists it, which the spec denied.
