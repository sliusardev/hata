<?php

namespace Hata\Panels;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use LogicException;

/**
 * The panels of the site, from the provider classes in `config/hata.php` → `panels`, by id in that order. Bound as a
 * singleton, so built once per application instance (a process, or one Octane worker for every request it serves),
 * once every provider has booted (`HataServiceProvider`, so a public request or a job knows every panel's resources
 * and pages too), never from a provider's `register()`: the first `all()` makes each provider and calls its `panel()`
 * once, then registers the resources and pages each panel lists as their appearances in it (`Resources::register()`,
 * `Pages::add()`), registering a class not registered yet. Code only: no query, no view. When the `Resources` or
 * `Pages` singleton is built anew after that (a test that rebuilds the registries), the next `all()` registers the
 * appearances into the new one again; the container tells it (resolving callbacks), so `all()` costs nothing more.
 *
 * Each panel's menu, topbar, dashboard and assets are created on their first call by id without building the panels:
 * the admin's are Hata's singletons (`Hata::menu()`, …), so a module's `Hata::menu()->add()` costs what it did; another
 * panel's are new objects kept with the panels. A panel is booted (`boot()`) the first time a request uses it: its
 * widgets join its dashboard and its plugins' and its provider's `boot()` run, once.
 */
final class Panels
{
    /**
     * Ids a panel may not take: they are the prefixes of other route names (`account.*`, `home`, …).
     *
     * @var list<string>
     */
    public const array RESERVED_IDS = [
        'account', 'home', 'dashboard', 'login', 'logout', 'register', 'password', 'verification', 'two-factor',
        'passkeys', 'livewire', 'settings', 'hata', 'media', 'payments', 'storage',
    ];

    /**
     * Every panel built, in config order, duplicates included (for `validate()`).
     *
     * @var list<Panel>|null
     */
    private ?array $built = null;

    /**
     * Whether `all()` is building the panels now, so a provider's `panel()` or a plugin's `register()` that asks for
     * them is refused instead of building them again without end.
     */
    private bool $building = false;

    /**
     * The panels by id, the first of each id.
     *
     * @var array<string, Panel>
     */
    private array $panels = [];

    /**
     * Whether a `Resources` or `Pages` singleton was built after the appearances were registered (a test that rebuilds
     * the registries), so the next `all()` registers them again: a flag the container's resolving callbacks set, so
     * `all()` itself looks nothing up.
     */
    private bool $registriesChanged = false;

    public function __construct()
    {
        $changed = function (): void {
            $this->registriesChanged = true;
        };

        // a singleton's resolving callbacks run only when it is built, not on each make()
        app()->afterResolving(Resources::class, $changed);
        app()->afterResolving(Pages::class, $changed);
    }

    /**
     * What runs for each panel as it boots (`booting()`).
     *
     * @var list<Closure(Panel): void>
     */
    private array $booting = [];

    /**
     * The ids of the panels booted (`boot()`).
     *
     * @var array<string, true>
     */
    private array $booted = [];

    /**
     * @var array<string, AdminMenu>
     */
    private array $menus = [];

    /**
     * @var array<string, AdminTopbar>
     */
    private array $topbars = [];

    /**
     * @var array<string, DashboardWidgets>
     */
    private array $dashboards = [];

    /**
     * @var array<string, AdminAssets>
     */
    private array $assets = [];

    /**
     * @return array<string, Panel>
     *
     * @throws InvalidArgumentException when a listed class is not a panel provider
     * @throws LogicException when asked for while the panels are being built
     */
    public function all(): array
    {
        if ($this->built !== null) {
            if ($this->registriesChanged) {
                $this->registerAppearances();
            }

            return $this->panels;
        }

        if ($this->building) {
            throw new LogicException('The panels were asked for while they are being built. A provider\'s panel() and a plugin\'s register() only configure the panel: move menu(), topbar(), dashboard(), assets() and addresses to boot().');
        }

        $this->building = true;

        try {
            $this->built = $this->build();
        } finally {
            $this->building = false;
        }

        foreach ($this->built as $panel) {
            $panel->markBuilt();
            $this->panels[$panel->getId()] ??= $panel;
        }

        $this->registerAppearances();

        return $this->panels;
    }

    /**
     * @return list<Panel>
     */
    private function build(): array
    {
        $built = [];

        /** @var list<mixed> $classes a config cache built before the key existed has none */
        $classes = config('hata.panels') ?? [AdminPanelProvider::class];

        foreach ($classes as $class) {
            if (! is_string($class) || ! is_subclass_of($class, PanelProvider::class)) {
                throw new InvalidArgumentException(sprintf(
                    'The panel provider [%s] (config hata.panels) is not a subclass of %s.',
                    is_string($class) ? $class : get_debug_type($class),
                    PanelProvider::class,
                ));
            }

            $provider = app()->make($class);
            $built[] = $provider->panel(new Panel($provider));
        }

        return $built;
    }

    /**
     * Boots the panel the first time it is used (`CurrentPanel::set()`, or its menu, topbar, dashboard or assets read
     * through the `Panel`): its `widgets()` join its dashboard and its `viteTheme()` its assets, the `booting()` callbacks run, then its plugins'
     * `boot()`, then its provider's. Once per panel; a panel not built by `Panels` (made by hand) is left alone.
     */
    public function boot(Panel $panel): void
    {
        $id = $panel->getId();

        if (isset($this->booted[$id]) || $this->find($id) !== $panel) {
            return;
        }

        $this->booted[$id] = true;
        $dashboard = $this->dashboard($id);

        foreach ($panel->getWidgets() as $widget) {
            $dashboard->add($widget);
        }

        if (($theme = $panel->getViteTheme()) !== null) {
            $this->assets($id)->add($theme['buildDirectory'], $theme['entries']);
        }

        foreach ($this->booting as $callback) {
            $callback($panel);
        }

        foreach ($panel->getPlugins() as $plugin) {
            $plugin->boot($panel);
        }

        $panel->provider()->boot($panel);
    }

    /**
     * Runs the callback for each panel as it boots (`boot()`), before its provider's `boot()`: where Hata adds its
     * entries to a panel's menu. For a panel booted already the callback runs at once (after its provider's `boot()`,
     * which has run); the panel is not booted again.
     *
     * @param  Closure(Panel): void  $callback
     */
    public function booting(Closure $callback): void
    {
        $this->booting[] = $callback;

        foreach (array_keys($this->booted) as $id) {
            $callback($this->panels[$id]);
        }
    }

    /**
     * Registers the resources and pages each panel lists as their appearances in it, into the current registries.
     */
    private function registerAppearances(): void
    {
        $resources = app(Resources::class);
        $pages = app(Pages::class);

        foreach ($this->panels as $id => $panel) {
            // what a registry holds already (when only one of the two was rebuilt) is not added again, so the
            // registries' refusal of a class added twice to one panel never fires here
            foreach ($panel->getResources() as $class) {
                $registered = $resources->byClass($class);

                if ($registered === null || ! in_array($id, $resources->panelsOf($registered), true)) {
                    $resources->register($registered ?? app()->make($class), $id);
                }
            }

            foreach ($panel->getPages() as $class) {
                if (! $pages->appearsIn($class, $id)) {
                    $pages->add($class, $id);
                }
            }
        }

        // the registries resolved above, if they were built just now, hold the appearances already
        $this->registriesChanged = false;
    }

    /**
     * The id of the panel `resolve()` picks, without building the panels when there is one id only (a page of the
     * admin alone, as while the registries are built): for route names, which need no `Panel`.
     *
     * @param  list<string>  $ids
     */
    public function resolveId(array $ids): ?string
    {
        return count($ids) === 1 ? $ids[0] : $this->resolve($ids)?->getId();
    }

    /**
     * The panel a resource or page appearing in the panels of `$ids` is served in: the current panel when it is one of
     * them, else the first of them in config order; null when there is none.
     *
     * @param  list<string>  $ids
     */
    public function resolve(array $ids): ?Panel
    {
        if ($ids === []) {
            return null;
        }

        $current = app(CurrentPanel::class)->get();

        if ($current !== null && in_array($current->getId(), $ids, true)) {
            return $current;
        }

        foreach ($this->all() as $id => $panel) {
            if (in_array($id, $ids, true)) {
                return $panel;
            }
        }

        return null;
    }

    /**
     * Whether a panel is always light (`darkMode(false)`): only then does the head add the script that keeps the stored
     * appearance off that panel's pages, so a site without one prints nothing more.
     */
    public function hasLightOnlyPanel(): bool
    {
        foreach ($this->all() as $panel) {
            if (! $panel->hasDarkMode()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws InvalidArgumentException for an unknown id
     */
    public function get(string $id): Panel
    {
        return $this->find($id) ?? throw new InvalidArgumentException("Unknown panel [{$id}].");
    }

    public function find(string $id): ?Panel
    {
        return $this->all()[$id] ?? null;
    }

    public function admin(): Panel
    {
        return $this->get('admin');
    }

    /**
     * The first panel, in config order, the user may enter (the gate `hata.panel`, so a super admin's is the first).
     */
    public function firstFor(HataUser $user): ?Panel
    {
        foreach ($this->all() as $panel) {
            if (Gate::forUser($user)->allows('hata.panel', $panel)) {
                return $panel;
            }
        }

        return null;
    }

    /**
     * The panel whose chrome (brand, menu, top bar, colours, assets) the layout draws: the current panel, else (outside
     * every panel, as the account pages) the first the user may enter; null when they may enter none, or for a guest.
     * Nothing is remembered between requests.
     */
    public function chromeFor(?HataUser $user): ?Panel
    {
        return app(CurrentPanel::class)->get() ?? ($user !== null ? $this->firstFor($user) : null);
    }

    public function menu(string $id): AdminMenu
    {
        return $id === 'admin' ? app(AdminMenu::class) : $this->menus[$id] ??= (new AdminMenu)->inheritGroupsFrom(app(AdminMenu::class));
    }

    public function topbar(string $id): AdminTopbar
    {
        return $id === 'admin' ? app(AdminTopbar::class) : $this->topbars[$id] ??= new AdminTopbar;
    }

    public function dashboard(string $id): DashboardWidgets
    {
        return $id === 'admin' ? app(DashboardWidgets::class) : $this->dashboards[$id] ??= new DashboardWidgets;
    }

    public function assets(string $id): AdminAssets
    {
        return $id === 'admin' ? app(AdminAssets::class) : $this->assets[$id] ??= new AdminAssets;
    }

    /**
     * Refuses panels that cannot have their routes, before they are registered: no panel `admin`, or one whose
     * provider is not `AdminPanelProvider` (or a subclass), or whose path is not `hata.panel.path`; an id twice, not lowercase letters, digits and hyphens, or
     * one of `RESERVED_IDS`; a path twice, or (another panel's) one `PanelPath::resolve()` refuses. The admin's path is
     * resolved by routes/admin.php as it loads, before the site's routes, so it is not resolved again here. Each message names the panel and its
     * path.
     *
     * @throws InvalidArgumentException
     */
    public function validate(): void
    {
        $this->all();
        $ids = [];
        $paths = [];

        foreach ((array) $this->built as $panel) {
            $id = $panel->getId();
            $path = $panel->getPath();
            $refuse = fn (string $problem): InvalidArgumentException => new InvalidArgumentException("The panel [{$id}] at the path [{$path}] cannot be registered: {$problem}.");

            if (isset($ids[$id])) {
                throw $refuse("another panel already has the id [{$id}]");
            }

            if (preg_match(PanelPath::PATTERN, $id) !== 1) {
                throw $refuse('its id must be lowercase letters, digits and hyphens');
            }

            if (in_array($id, self::RESERVED_IDS, true)) {
                throw $refuse("its id is reserved: other route names start with [{$id}]");
            }

            if ($id === 'admin' && ! $panel->provider() instanceof AdminPanelProvider) {
                throw new InvalidArgumentException(sprintf(
                    'The panel [admin] must come from %s or a subclass of it; [%s] is not.',
                    AdminPanelProvider::class,
                    $panel->provider()::class,
                ));
            }

            // Hata's own admin routes (routes/admin.php) sit at the configured path: the admin panel's must too
            if ($id === 'admin' && $path !== PanelPath::configured()) {
                throw $refuse(sprintf(
                    'its path differs from HATA_PANEL_PATH (hata.panel.path) "%s", where Hata\'s own admin routes are; set HATA_PANEL_PATH to change the admin\'s path instead of path() in %s',
                    PanelPath::configured(),
                    $panel->provider()::class,
                ));
            }

            if (isset($paths[$path])) {
                throw PanelPath::refuse($path, $id, "the panel [{$paths[$path]}] already uses it");
            }

            // the admin's path is resolved where Hata's own admin routes load (routes/admin.php), before the site's
            // routes: resolving it again here, after them, would refuse a site route under it accepted before panels
            if ($id !== 'admin') {
                PanelPath::resolve($path, $id);
            }

            $ids[$id] = true;
            $paths[$path] = $id;
        }

        if (! isset($ids['admin'])) {
            throw new InvalidArgumentException('No panel has the id [admin]: config hata.panels must list '.AdminPanelProvider::class.' or a subclass of it.');
        }
    }
}
