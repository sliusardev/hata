<?php

namespace Hata\Panels;

use Hata\Contracts\HataUser;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * The panels of the site, from the provider classes in `config/hata.php` → `panels`, by id in that order. Bound as a
 * singleton and built on first use, never from a provider's `register()`: the first `all()` (the route registrar,
 * `ServePanel`, the layout, an address) makes each provider and calls its `panel()` once for the request, then
 * registers the resources and pages each panel lists as their appearances in it (`Resources::register()`,
 * `Pages::add()`), registering a class not registered yet. Code only: no query, no view.
 *
 * Each panel's menu, topbar, dashboard and assets are created on their first call by id without building the panels:
 * the admin's are Hata's singletons (`Hata::menu()`, …), so a module's `Hata::menu()->add()` costs what it did; another
 * panel's are new objects kept for the request.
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
        'passkeys', 'livewire', 'settings', 'hata', 'media', 'storage',
    ];

    /**
     * Every panel built, in config order, duplicates included (for `validate()`).
     *
     * @var list<Panel>|null
     */
    private ?array $built = null;

    /**
     * The panels by id, the first of each id.
     *
     * @var array<string, Panel>
     */
    private array $panels = [];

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
     */
    public function all(): array
    {
        if ($this->built !== null) {
            return $this->panels;
        }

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

        $this->built = $built;

        foreach ($built as $panel) {
            $this->panels[$panel->getId()] ??= $panel;
        }

        $resources = app(Resources::class);
        $pages = app(Pages::class);

        foreach ($this->panels as $id => $panel) {
            foreach ($panel->getResources() as $class) {
                $resources->register($resources->byClass($class) ?? app()->make($class), $id);
            }

            foreach ($panel->getPages() as $class) {
                $pages->add($class, $id);
            }
        }

        return $this->panels;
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

    public function menu(string $id): AdminMenu
    {
        return $id === 'admin' ? app(AdminMenu::class) : $this->menus[$id] ??= new AdminMenu;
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
     * provider is not `AdminPanelProvider` (or a subclass); an id twice, not lowercase letters, digits and hyphens, or
     * one of `RESERVED_IDS`; a path twice, or one `PanelPath::resolve()` refuses. Each message names the panel and its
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

            if (isset($paths[$path])) {
                throw PanelPath::refuse($path, $id, "the panel [{$paths[$path]}] already uses it");
            }

            PanelPath::resolve($path, $id);

            $ids[$id] = true;
            $paths[$path] = $id;
        }

        if (! isset($ids['admin'])) {
            throw new InvalidArgumentException('No panel has the id [admin]: config hata.panels must list '.AdminPanelProvider::class.' or a subclass of it.');
        }
    }
}
