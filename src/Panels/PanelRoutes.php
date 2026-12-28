<?php

namespace Hata\Panels;

use Hata\Http\Controllers\Admin\ClusterController;
use Hata\Http\Middleware\AuthorizeResourcePage;
use Hata\Http\Middleware\ServePanel;
use Hata\Pages\PageEntry;
use Hata\Pages\Pages;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * Registers the routes of the pages and resources that appear in a panel, and of the clusters with a path of their
 * own (outside every panel). Run once every provider has booted (routes/admin.php), so a page or resource a module
 * adds in its boot() gets its routes; a cached route list holds them all and runs none of this. No query: the
 * registries are code.
 *
 * Every route of a panel is in one group: prefix the panel's path; middleware `web`, the panel's `middleware()`,
 * `auth`, `verified` (and the admin's `can:admin.access`), `ServePanel:<id>`, the panel's `authMiddleware()`; and the
 * route default `panel` (its id), which the panel's Livewire components read when they mount.
 *
 * - Every panel, the admin too, gets its dashboard at `/` (`<id>.dashboard`): the `Dashboard` subclass keyed
 *   `dashboard` its pages list (`Pages::dashboardFor()`), else Hata's `Hata\Pages\Dashboard`.
 * - Each page at `<path>/<key>` (in a cluster `<path>/<cluster key>/<slug>`), named `<id>.pages.<key>`, with its
 *   `routeMiddleware()`; each cluster at `<path>/<cluster key>` (`<id>.clusters.<key>`), the redirect to the first of
 *   its pages the user may open in the panel. A first segment another route of the panel takes (in the admin, Hata's
 *   own sections and a module's admin routes; in another panel, its resources' keys) or one address twice is refused.
 * - A resource in a cluster (`Resource::cluster()`) at `<path>/<cluster key>/<slug>` (list), `…/create` and
 *   `…/{record}/edit` (a group has its list only), named `<id>.<cluster key>.<slug>.index|create|edit`, registered
 *   with the cluster's pages (one address twice is refused), never by its kind's routes; its cluster's redirect too.
 * - The resources: a page a resource replaces (`Resource::getPages()`) first, at its key's own address, named
 *   `<id>.resources.pages.<key>.<page>`; then the generic `<id>.resources.index|create|edit` at
 *   `<resourcePrefix>/{resource}…` (`resources/` in the admin, nothing in another panel), `{resource}` held to the keys
 *   of the panel's resources. A core resource (users, roles) only in the admin, at `<admin>/<key>`, named
 *   `admin.<key>.<page>`.
 */
final class PanelRoutes
{
    /**
     * @throws InvalidArgumentException when a page or a cluster cannot have its route
     */
    public function register(Panel $panel): void
    {
        $this->registerDashboard($panel);
        $this->registerPages($panel);
        $this->registerResources($panel);

        // the names are set fluently, after the routes joined the list
        Route::getRoutes()->refreshNameLookups();
    }

    /**
     * The clusters with a path of their own, outside every panel: `auth` (and the admin's `verified` and
     * `can:admin.access` when the cluster requires panel access), each at a first segment no route registered so far
     * takes, under route names no route has; its pages at `<path>/<slug>` named `<cluster key>.<slug>`, its redirect
     * at `<path>` named `<cluster key>`.
     *
     * @throws InvalidArgumentException when a cluster cannot have its routes
     */
    public function registerOwnPathClusters(): void
    {
        $registry = app(Pages::class);

        foreach ($registry->clusters() as $key => $cluster) {
            $clusterPath = $cluster->path();

            if ($clusterPath === null) {
                continue;
            }

            $clusterClass = $cluster::class;

            Route::getRoutes()->refreshNameLookups();
            $segment = explode('/', $clusterPath)[0];

            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (explode('/', trim($route->uri(), '/'))[0] === $segment) {
                    throw new InvalidArgumentException("The cluster [{$clusterClass}] cannot have its routes: the first segment [{$segment}] of its path [{$clusterPath}] is already the route [{$route->uri()}].");
                }
            }

            $clusterPages = $registry->pagesOf($key);
            $names = [$cluster->routeName(), ...array_map(fn (PageEntry $page): string => $page->route(), $clusterPages)];

            foreach ($names as $name) {
                if (Route::has($name)) {
                    throw new InvalidArgumentException("The cluster [{$clusterClass}] cannot have its routes: the route name [{$name}] is already taken.");
                }
            }

            $middleware = $cluster->requiresAdminAccess() ? ['web', 'auth', 'verified', 'can:admin.access'] : ['web', 'auth', 'verified'];

            Route::middleware($middleware)->group(function () use ($cluster, $clusterPath, $clusterPages, $key) {
                foreach ($clusterPages as $page) {
                    Route::livewire($page->path(), $page->class)->middleware($page->page->routeMiddleware())->name($page->route());
                }

                Route::get($clusterPath, ClusterController::class)->defaults('cluster', $key)->name($cluster->routeName());
            });
        }

        Route::getRoutes()->refreshNameLookups();
    }

    /**
     * The middleware of the panel's route group.
     *
     * @return list<string>
     */
    public static function middleware(Panel $panel): array
    {
        return [
            'web',
            ...$panel->getMiddleware(),
            'auth',
            'verified',
            ...($panel->isAdmin() ? ['can:admin.access'] : []),
            ServePanel::class.':'.$panel->getId(),
            ...$panel->getAuthMiddleware(),
        ];
    }

    /**
     * Gives Hata's own admin routes (routes/admin.php, registered as it loads, before the panels are built) the admin
     * panel's `middleware()` and `authMiddleware()`, in the order of `middleware()`, each route's own middleware after
     * them. Nothing changes when the admin panel adds none.
     *
     * @param  array<RoutingRoute>  $routes  the routes of the built-in group
     * @param  list<string>  $groupMiddleware  the middleware they got from their groups (`web` and the built-in group's)
     */
    public static function applyAdminMiddleware(Panel $admin, array $routes, array $groupMiddleware): void
    {
        if ($admin->getMiddleware() === [] && $admin->getAuthMiddleware() === []) {
            return;
        }

        $panelMiddleware = self::middleware($admin);

        foreach ($routes as $route) {
            $own = array_slice($route->middleware(), count($groupMiddleware));
            $route->action['middleware'] = [...$panelMiddleware, ...$own];
            $route->computedMiddleware = null;
        }
    }

    private function registerDashboard(Panel $panel): void
    {
        $class = app(Pages::class)->dashboardFor($panel->getId());
        $middleware = app()->make($class)->routeMiddleware();

        $this->group($panel, function () use ($panel, $class, $middleware): void {
            Route::livewire('/', $class)
                ->defaults('panel', $panel->getId())
                ->name($panel->routeName('dashboard'))
                ->middleware($middleware);
        });
    }

    /**
     * @throws InvalidArgumentException
     */
    private function registerPages(Panel $panel): void
    {
        $id = $panel->getId();
        $registry = app(Pages::class);
        $pages = $registry->in($id);
        $resources = app(Resources::class);
        $clustered = array_filter($resources->in($id), fn (Resource $resource): bool => $resource->cluster() !== null);

        if ($pages === [] && $clustered === []) {
            return;
        }

        // outside the admin the resources sit at their keys, those in a cluster under it
        $taken = $panel->isAdmin() ? Pages::takenSegments() : array_keys(array_diff_key($resources->in($id), $clustered));

        $this->group($panel, function () use ($panel, $id, $registry, $pages, $taken, $clustered): void {
            $paths = [];
            $clusters = [];

            foreach ($pages as $page) {
                $path = $page->path();
                $segment = explode('/', $path)[0];

                if (in_array($segment, $taken, true) && ! ($panel->isAdmin() && $registry->ownsSection($page))) {
                    throw new InvalidArgumentException($panel->isAdmin()
                        ? "The page [{$page->class}] cannot have its route: its first segment [{$segment}] is the first segment of another admin route."
                        : "The page [{$page->class}] cannot have its route in the panel [{$id}]: its first segment [{$segment}] is the key of a resource of the panel.");
                }

                // two pages at one address: a modify() moved a page into a cluster where its slug is taken
                if (isset($paths[$path])) {
                    throw new InvalidArgumentException("The page [{$page->class}] cannot have its route: its address [{$path}] is already the page [{$paths[$path]}].");
                }

                $paths[$path] = $page->class;
                Route::livewire($path, $page->class)
                    ->middleware($page->page->routeMiddleware())
                    ->defaults('panel', $id)
                    ->name($page->route($panel));

                if ($page->cluster !== null) {
                    $clusters[$page->cluster->key()] ??= $page->cluster;
                }
            }

            // a resource in a cluster: its list, and its create and edit pages where it has a form (a group has none),
            // under the cluster (`<cluster key>/<slug>`), each a page it replaces or Hata's own; the route default
            // `cluster` keeps the segment out of `Pages::takenSegments()`
            foreach ($clustered as $key => $resource) {
                $cluster = $resource->clusterInstance();

                if ($cluster === null) {
                    continue;
                }

                if (in_array($cluster->key(), $taken, true)) {
                    throw new InvalidArgumentException('The resource ['.$resource::class."] cannot have its route in the panel [{$id}]: its cluster's key [{$cluster->key()}] is the first segment of another route of the panel.");
                }

                $replaced = $resource->getPages();
                $base = $cluster->key().'/'.$resource->slug();

                foreach (['index' => '', 'create' => '/create', 'edit' => '/{record}/edit'] as $page => $suffix) {
                    if ($page !== 'index' && ($resource->isGroup() || ($replaced[$page] ?? null) === false)) {
                        continue;
                    }

                    $path = $base.$suffix;

                    if (isset($paths[$path])) {
                        throw new InvalidArgumentException('The resource ['.$resource::class."] cannot have its route: its address [{$path}] is already the page [{$paths[$path]}].");
                    }

                    $paths[$path] = $resource::class;
                    $route = Route::livewire($path, $replaced[$page] ?? "hata::admin.resources.{$page}")
                        ->defaults('resource', $key)
                        ->defaults('panel', $id)
                        ->defaults('cluster', $cluster->key())
                        ->whereNumber('record')
                        ->name($resource->routeName($page, $panel));

                    if (isset($replaced[$page])) {
                        $route->middleware(AuthorizeResourcePage::class.':'.$page);
                    }
                }

                $clusters[$cluster->key()] ??= $cluster;
            }

            // in the order of the panel's clusters (its pages' first, then those of resources alone)
            foreach (array_keys($registry->clustersIn($id)) as $key) {
                if (isset($clusters[$key])) {
                    Route::get($key, ClusterController::class)
                        ->defaults('cluster', $key)
                        ->defaults('panel', $id)
                        ->name($clusters[$key]->routeName($panel));
                }
            }
        });
    }

    private function registerResources(Panel $panel): void
    {
        $id = $panel->getId();
        $registry = app(Resources::class);
        $resources = $registry->in($id);

        if ($resources === []) {
            return;
        }

        $prefix = $panel->resourcePrefix() === '' ? '' : $panel->resourcePrefix().'/';

        $this->group($panel, function () use ($panel, $id, $registry, $resources, $prefix): void {
            foreach ($resources as $key => $resource) {
                $pages = $resource->getPages();

                // a content type's pages are content's routes (`admin.content.*`); a resource in a cluster has the
                // cluster's (`registerPages()`)
                if ($resource->kind() === ResourceKind::Content || $resource->cluster() !== null) {
                    continue;
                }

                foreach (['index' => '', 'create' => '/create', 'edit' => '/{record}/edit'] as $page => $path) {
                    // a page the resource does without; at a site's generic address `ResourceFormPage` answers 404
                    if (($pages[$page] ?? null) === false) {
                        continue;
                    }

                    if ($resource->kind() === ResourceKind::Core) {
                        // Hata's own resource at `<admin>/<key>`, named `admin.<key>.<page>`, in the admin only:
                        // Hata's generic page, or the one the resource (a site's subclass) puts in its place, guarded
                        // as a replaced page is.
                        if (! $panel->isAdmin()) {
                            break;
                        }

                        $route = Route::livewire("{$key}{$path}", $pages[$page] ?? "hata::admin.resources.{$page}")
                            ->defaults('resource', $key)
                            ->defaults('panel', $id)
                            ->whereNumber('record')
                            ->name($panel->routeName("{$key}.{$page}"));

                        if (isset($pages[$page])) {
                            $route->middleware(AuthorizeResourcePage::class.':'.$page);
                        }

                        continue;
                    }

                    if (isset($pages[$page])) {
                        Route::livewire("{$prefix}{$key}{$path}", $pages[$page])
                            ->defaults('resource', $key)
                            ->defaults('panel', $id)
                            ->whereNumber('record')
                            ->middleware(AuthorizeResourcePage::class.':'.$page)
                            ->name($panel->routeName("resources.pages.{$key}.{$page}"));
                    }
                }
            }

            $pattern = $registry->pattern($id);

            Route::livewire("{$prefix}{resource}", 'hata::admin.resources.index')->where('resource', $pattern)->defaults('panel', $id)->name($panel->routeName('resources.index'));
            Route::livewire("{$prefix}{resource}/create", 'hata::admin.resources.create')->where('resource', $pattern)->defaults('panel', $id)->name($panel->routeName('resources.create'));
            Route::livewire("{$prefix}{resource}/{record}/edit", 'hata::admin.resources.edit')->where('resource', $pattern)->whereNumber('record')->defaults('panel', $id)->name($panel->routeName('resources.edit'));
        });
    }

    private function group(Panel $panel, \Closure $routes): void
    {
        Route::middleware(self::middleware($panel))->prefix($panel->getPath())->group($routes);
    }
}
