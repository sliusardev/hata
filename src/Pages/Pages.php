<?php

namespace Hata\Pages;

use Closure;
use Countable;
use Hata\Actions\ActionList;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\Layout\Component;
use Hata\Tables\Columns\Layout\Stack;
use Hata\Tables\ContentGrid;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Record;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use WeakMap;

/**
 * The site's and its modules' pages (`Hata\Pages\Page` subclasses), by key: those listed in `config/hata.php` →
 * `pages` are added when the singleton is built, before any provider boots, and a module adds its own with
 * `Hata::pages()->add(ReportsPage::class)` in its provider's `boot()`. Each page gets the route `<admin>/<key>`
 * (registered by routes/admin.php once every provider has booted), a menu item and, with the default
 * `permission()`, the permission group `<key>` with the action `view`, labelled by the site's `hata_permissions` lines.
 * Its `table()` columns and `filters()` are compiled into the list registries under `pages.<key>` (as a resource's
 * are under `resources.<key>`), so a module adds, changes or removes them with `Hata::columns('pages.<key>')` and
 * `Hata::filters(...)`, and the page's table reads them from there; its actions (`getHeaderActions()`,
 * `recordActions()`, `toolbarActions()`) are compiled once here to refuse a mistake early, and per request by the page
 * itself (`ActionList`), a module's `Hata::recordActions('pages.<key>')` … applied after them. A page whose table shows array records
 * (`records()` declared) is refused when its `$model` is not a `Hata\Tables\Record`, or it has a relation filter, a
 * count or a related column: each needs a query; a page with `table()` columns and neither `$model` nor `records()`
 * is refused too.
 *
 * The declaration is read from an instance made once per page, as `Resources` keeps its resources. Unlike the other
 * registries, a page that cannot be registered is refused at once, since its route and permission would otherwise be
 * half made: a class that is not a `Page`, a key that is not lowercase letters, digits and hyphens, a key another page
 * has, a key that is the first segment of one of the admin's own pages, and a default permission whose group (a
 * resource's, a content type's) exists already. `remove()` and `modify()` work as in `Registry` (a removed page has no
 * route and no menu item; its permission stays registered).
 *
 * Hata's own pages (the Themes and Maintenance pages) are added with `addOwn()` by HataServiceProvider when the
 * singleton is built, before the config's, so a site's page cannot take their keys. A site or a module may remove them
 * or change their menu entry, never their permission (`modify()` refuses a change of it at once, and so does `add()`
 * of an entry of their class with another one), and their keys stay theirs after a `remove()`, since the routes under
 * them (`admin.pages.<key>.*`) stay.
 *
 * The panels' dashboards are not entries: a `Dashboard` subclass that keeps the key `dashboard`, added for a panel
 * (`config/hata.php` → `pages` for the admin, a panel's `pages()`), is that panel's dashboard (`dashboardFor()`), served
 * at its root; a panel without one serves Hata's `Dashboard`. One panel's dashboard never touches another's. No other
 * page may take the key `dashboard`. A `Dashboard` subclass with a key of its own is a page as any other (a second
 * dashboard). A dashboard that declares `table()` columns or `filters()` is refused: its `$filters` are its filters
 * form's state. A panel's dashboard opens to every user of the panel at its root, so a replacement that declares a
 * `permission()` or a `cluster()` is refused, and so is the same class added twice for one panel; `remove('dashboard')`
 * and `modify('dashboard')` are refused too (a panel always has a dashboard: replace it with a subclass).
 *
 * @extends Registry<PageEntry>
 */
final class Pages extends Registry
{
    /**
     * The first segments of Hata's own admin pages (routes/admin.php); a test checks the list against the routes.
     *
     * @var list<string>
     */
    public const array RESERVED = ['content', 'media', 'users', 'roles', 'forms', 'form-messages', 'channels', 'outgoing-messages', 'payments', 'payment-gateways', 'redirects', 'resources'];

    /**
     * The segments the panels' page and cluster routes are named under (`<panel>.pages.<key>`,
     * `<panel>.clusters.<key>`), which a cluster holding a resource may not take as its key.
     *
     * @var list<string>
     */
    public const array ROUTE_NAME_SEGMENTS = ['pages', 'clusters'];

    /**
     * Keys of Hata's own screens that are not pages but answer a page's widget target (`pages.<key>`): a page of that
     * key would share their widgets.
     *
     * @var array<string, string>
     */
    public const array OWN_TARGET_KEYS = ['theme-settings' => "the theme settings' widget target (pages.theme-settings)"];

    /**
     * `takenSegments()`'s answer, by route collection: the number of routes (0 for a cached list, never counted) and the
     * admin path it was read with, and the segments. A route added since (or another admin path) reads the routes again.
     *
     * @var WeakMap<RouteCollectionInterface, array{int, string, list<string>}>|null
     */
    private static ?WeakMap $taken = null;

    /**
     * Hata's own pages (`addOwn()`), by key: their class and the permission it declares.
     *
     * @var array<string, array{class: class-string<Page>, permission: string|Closure|null, cluster: class-string<Cluster>|null}>
     */
    private array $own = [];

    /**
     * Hata's own clusters (`addOwnCluster()`), by key: their class, for good.
     *
     * @var array<string, class-string<Cluster>>
     */
    private array $ownClusters = [];

    /**
     * The clusters of the pages added so far, made once per class, by class.
     *
     * @var array<class-string<Cluster>, Cluster>
     */
    private array $clusterInstances = [];

    /**
     * The keys those clusters hold, by key: their class. A key stays held after its pages are removed, as a page's
     * permission stays registered.
     *
     * @var array<string, class-string<Cluster>>
     */
    private array $clusterKeys = [];

    /**
     * The card layouts of the pages whose `table()` arranges its columns with layout components, by key.
     *
     * @var array<string, Stack>
     */
    private array $layouts = [];

    /**
     * The panels each page appears in, by key, in the order it was added to them.
     *
     * @var array<string, list<string>>
     */
    private array $panels = [];

    /**
     * Each panel's own dashboard (a `Dashboard` subclass keyed `dashboard`), by panel id.
     *
     * @var array<string, class-string<Dashboard>>
     */
    private array $dashboards = [];

    public function __construct(private readonly PermissionRegistry $permissions) {}

    /**
     * The card layout of a page's table (`table()` with `Stack`/`Split`, kept when the page registers), or null when
     * its cards draw the columns one per line.
     */
    public function layout(string $key): ?Stack
    {
        return $this->layouts[$key] ?? null;
    }

    public function name(): string
    {
        return 'page';
    }

    /**
     * @throws InvalidArgumentException for the panels' dashboard: a panel always has one
     */
    public function remove(string $key): static
    {
        if ($key === Dashboard::KEY) {
            throw new InvalidArgumentException('The dashboard cannot be removed: a panel always has one. Replace it with a subclass of '.Dashboard::class.' keyed dashboard, or remove its widgets (Hata::dashboard()->remove()).');
        }

        return parent::remove($key);
    }

    /**
     * As `Registry::modify()`: the change closure runs whenever the registry is read (every `find()` and `all()`), so it
     * must be pure. A change of the permission of one of Hata's own pages is refused at once (the closure is tried on
     * the entry as it stands): its permission is what guards its routes and actions. So is a change of its cluster:
     * its address and the routes under it are Hata's.
     *
     * @param  Closure(PageEntry): PageEntry  $change
     *
     * @throws InvalidArgumentException when the change gives one of Hata's own pages another permission or cluster, or
     *                                  aims at the panels' dashboard, which is no entry
     */
    public function modify(string $key, Closure $change): static
    {
        if ($key === Dashboard::KEY) {
            throw new InvalidArgumentException('The dashboard cannot be modified: it is no entry of the pages. Replace it with a subclass of '.Dashboard::class.' keyed dashboard.');
        }

        $own = $this->own[$key] ?? null;
        $entry = $own !== null ? $this->find($key) : null;

        if ($own !== null && $entry !== null && $entry->class === $own['class']) {
            $changed = $change($entry);

            if ($changed->permission !== $own['permission']) {
                throw self::ownPermissionLocked($key);
            }

            if (($changed->cluster === null ? null : $changed->cluster::class) !== $own['cluster']) {
                throw self::ownClusterLocked($key);
            }
        }

        return parent::modify($key, $change);
    }

    /**
     * The clusters of the pages in the registry (removals and changes applied), by key, in the order of their first
     * page. No query: code, read from the entries.
     *
     * @return array<string, Cluster>
     */
    public function clusters(): array
    {
        $clusters = [];

        foreach ($this->all() as $entry) {
            if ($entry->cluster !== null) {
                $clusters[$entry->cluster->key()] ??= $entry->cluster;
            }
        }

        return $clusters;
    }

    /**
     * The pages of a cluster, in the menu's order (`navigationSort()`, or the order a `modify()` gave the entry).
     *
     * @return list<PageEntry>
     */
    public function pagesOf(string $clusterKey): array
    {
        return array_values(array_filter($this->all(), fn (PageEntry $entry): bool => $entry->cluster?->key() === $clusterKey));
    }

    /**
     * The entries of a cluster, pages and resources (`Resource::cluster()`) together, in the menu's order (the pages'
     * `navigationSort()` or a `modify()`'s order, the resources' `navigationSort()`; a page before a resource of the
     * same order): its tabs, its redirect's candidates, its menu entry's. No query.
     *
     * @return list<ClusterEntry>
     */
    public function entriesOf(string $clusterKey): array
    {
        $entries = $this->pagesOf($clusterKey);

        foreach (app(Resources::class)->inCluster($clusterKey) as $resource) {
            $entries[] = new ResourceClusterEntry($resource);
        }

        // stable: equal orders keep pages first, each kind in its registry's order
        usort($entries, fn (ClusterEntry $a, ClusterEntry $b): int => $a->order() <=> $b->order());

        return $entries;
    }

    /**
     * The clusters of the pages and resources in the panel, by key, in the order of their first page, then those
     * that hold only resources. No query.
     *
     * @return array<string, Cluster>
     */
    public function clustersIn(string $panel): array
    {
        $clusters = [];

        foreach ($this->in($panel) as $entry) {
            if ($entry->cluster !== null) {
                $clusters[$entry->cluster->key()] ??= $entry->cluster;
            }
        }

        foreach (app(Resources::class)->in($panel) as $resource) {
            $cluster = $resource->clusterInstance();

            if ($cluster !== null) {
                $clusters[$cluster->key()] ??= $cluster;
            }
        }

        return $clusters;
    }

    /**
     * The cluster made for the class (by a page's or a resource's registration), or null. In memory.
     *
     * @param  class-string<Cluster>  $class
     */
    public function clusterInstance(string $class): ?Cluster
    {
        return $this->clusterInstances[$class] ?? null;
    }

    /**
     * The cluster of a resource (`Resource::cluster()`), made once per class and checked as a page's is
     * (`clusterOf()`); its key is then held as a page's cluster's is. A cluster with a path of its own is outside
     * every panel and holds pages only. For `Resources::register()`.
     *
     * @internal
     *
     * @param  string  $refusal  the start of a refusal's message ("The resource [X] cannot be registered")
     *
     * @throws InvalidArgumentException when the cluster cannot be used, or has a path of its own
     */
    public function clusterForResource(string $class, string $refusal): Cluster
    {
        $cluster = $this->clusterOf($class, $refusal);

        if ($cluster->path() !== null) {
            throw new InvalidArgumentException("{$refusal}: its cluster [{$class}] has a path of its own, outside the panels, where a resource has no routes.");
        }

        // a resource's routes are named `<panel>.<cluster key>.<slug>.*`: under `pages` or `clusters` they would be
        // named as a page's routes (`<panel>.pages.<key>`) or a cluster's redirect (`<panel>.clusters.<key>`)
        if (in_array($cluster->key(), self::ROUTE_NAME_SEGMENTS, true)) {
            throw new InvalidArgumentException("{$refusal}: its cluster's key [{$cluster->key()}] names the routes of the pages and clusters, so a cluster under it cannot hold a resource.");
        }

        $this->clusterKeys[$cluster->key()] = $cluster::class;

        return $cluster;
    }

    /**
     * Locks the key of one of Hata's own clusters (HataServiceProvider, before the site's pages), for good: no other
     * cluster and no page may take it, whether its pages are there or removed. For Hata's own clusters only.
     *
     * @internal
     *
     * @param  class-string<Cluster>  $class
     *
     * @throws InvalidArgumentException when the class is not a cluster, or its key is taken
     */
    public function addOwnCluster(string $class): static
    {
        $cluster = $this->clusterOf($class, "The cluster [{$class}] cannot be registered");
        $this->ownClusters[$cluster->key()] = $class;
        $this->clusterKeys[$cluster->key()] = $class;

        return $this;
    }

    /**
     * Adds one of Hata's own pages (HataServiceProvider, before the site's): its key stays its class's, and its
     * permission its own, for good. For Hata's own pages only: a site or a module adds its pages with `add()`.
     *
     * @internal
     *
     * @param  class-string<Page>  $class
     *
     * @throws InvalidArgumentException when the page cannot be registered
     */
    public function addOwn(string $class): static
    {
        return $this->register($class, true);
    }

    /**
     * Whether the page is Hata's own page of one of Hata's own sections (its key in `RESERVED`, such as `media`): its
     * route shares the section's first segment with the section's other routes, so the segment check leaves it out.
     */
    public function ownsSection(PageEntry $entry): bool
    {
        return ($this->own[$entry->key]['class'] ?? null) === $entry->class && in_array($entry->key, self::RESERVED, true);
    }

    private static function ownPermissionLocked(string $key): InvalidArgumentException
    {
        return new InvalidArgumentException("The permission of Hata's own page [{$key}] cannot be changed.");
    }

    private static function ownClusterLocked(string $key): InvalidArgumentException
    {
        return new InvalidArgumentException("The cluster of Hata's own page [{$key}] cannot be changed.");
    }

    /**
     * The cluster of a class, made once and checked: a `Cluster` whose key is lowercase letters, digits and hyphens,
     * not the first segment of the admin's own pages, not a page's key, and not another cluster class's key; whose
     * `path()`, if any, is such segments joined by `/`; and which, under the admin, requires `admin.access`.
     *
     * The checks run for every page added (they cost no query: the registry and the route list); the instance is
     * made once per class, or is the one an added `PageEntry` carries.
     *
     * @param  string  $refusal  the start of a refusal's message ("The page [X] cannot be registered")
     *
     * @throws InvalidArgumentException when the cluster cannot be used
     */
    private function clusterOf(string $class, string $refusal, ?Cluster $given = null): Cluster
    {
        if (! is_subclass_of($class, Cluster::class)) {
            throw new InvalidArgumentException("{$refusal}: its cluster [{$class}] is not a subclass of ".Cluster::class.'.');
        }

        $cluster = $given ?? $this->clusterInstances[$class] ?? app()->make($class);
        $key = $cluster->key();
        $refuse = fn (string $problem): InvalidArgumentException => new InvalidArgumentException("{$refusal}: its cluster's key [{$key}] {$problem}.");

        if (preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $key) !== 1) {
            throw $refuse('is not lowercase letters, digits and hyphens');
        }

        $path = $cluster->path();

        if ($path !== null && preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*(\/[a-z0-9]+(-[a-z0-9]+)*)*\z/', $path) !== 1) {
            throw new InvalidArgumentException("{$refusal}: its cluster's path [{$path}] is not lowercase letters, digits and hyphens, with / between segments.");
        }

        if ($path === null && ! $cluster->requiresAdminAccess()) {
            throw new InvalidArgumentException("{$refusal}: its cluster [{$class}] is under the admin, so it cannot open its pages without admin.access. Give it a path() of its own, or let requiresAdminAccess() return true.");
        }

        if (isset($this->ownClusters[$key]) && $this->ownClusters[$key] !== $class) {
            throw $refuse("is Hata's own cluster {$this->ownClusters[$key]}");
        }

        if (isset($this->clusterKeys[$key]) && $this->clusterKeys[$key] !== $class) {
            throw $refuse("is already the cluster {$this->clusterKeys[$key]}");
        }

        if (isset($this->own[$key])) {
            throw $refuse("is Hata's own page {$this->own[$key]['class']}");
        }

        $page = $this->find($key);

        if ($page !== null) {
            throw $refuse("is already the page {$page->class}");
        }

        if (in_array($key, self::takenSegments(), true)) {
            throw $refuse("is the first segment of the admin's own pages");
        }

        $this->clusterInstances[$class] ??= $cluster;

        return $cluster;
    }

    public function describe(Entry $entry): string
    {
        return "[{$entry->class}] at route [{$entry->route()}] in group [{$entry->page->navigationGroup()}]";
    }

    /**
     * Adds a page by its class (or an entry built for one) to the panel `$panel` (the admin by default:
     * `config/hata.php` → `pages` and `Hata::pages()->add()`; another panel adds the pages its `pages()` lists), and
     * registers its default permission. A class added already is not registered again: the panel is added to its
     * appearances (the first entry stands), so one class in two panels is one page with one permission; the same class
     * twice for one panel is refused, as before panels. A page in a
     * cluster with a path of its own is outside every panel, whatever `$panel` says.
     *
     * @param  PageEntry|class-string<Page>  $page
     *
     * @throws InvalidArgumentException when the page cannot be registered
     */
    public function add(Entry|string $page, string $panel = 'admin'): static
    {
        return $this->register($page, false, $panel);
    }

    /**
     * The pages that appear in the panel, by key, in the order of `all()`. A page in a cluster with a path of its own
     * appears in none. In memory.
     *
     * @return array<string, PageEntry>
     */
    public function in(string $panel): array
    {
        $pages = [];

        foreach ($this->all() as $entry) {
            if ($entry->underAdmin() && in_array($panel, $this->panels[$entry->key] ?? [], true)) {
                $pages[$entry->key] = $entry;
            }
        }

        return $pages;
    }

    /**
     * Whether the page class appears in the panel already (what `Panels` asks before it adds a panel's pages, so that
     * adding them again into a registry that holds them is no duplicate).
     *
     * @param  class-string<Page>  $class
     */
    public function appearsIn(string $class, string $panel): bool
    {
        if (($this->dashboards[$panel] ?? null) === $class) {
            return true;
        }

        foreach ($this->panels as $key => $panels) {
            if (in_array($panel, $panels, true) && $this->find($key)?->class === $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * The dashboard served at the panel's root: the `Dashboard` subclass keyed `dashboard` added for that panel, else
     * Hata's `Dashboard`. In memory.
     *
     * @return class-string<Dashboard>
     */
    public function dashboardFor(string $panel): string
    {
        return $this->dashboards[$panel] ?? Dashboard::class;
    }

    /**
     * The ids of the panels the page of the key appears in; none for a page not registered (or removed) and for a
     * page in a cluster with a path of its own.
     *
     * @return list<string>
     */
    public function panelsOf(string $key): array
    {
        $entry = $this->find($key);

        return $entry !== null && $entry->underAdmin() ? $this->panels[$key] ?? [] : [];
    }

    /**
     * @param  PageEntry|class-string<Page>  $page
     *
     * @throws InvalidArgumentException when the page cannot be registered
     */
    private function register(Entry|string $page, bool $own, string $panel = 'admin'): static
    {
        $class = is_string($page) ? $page : $page->class;

        if (! is_subclass_of($class, Page::class)) {
            throw new InvalidArgumentException("The page [{$class}] is not a subclass of ".Page::class.'.');
        }

        $instance = $page instanceof PageEntry ? $page->page : app()->make($class);
        $key = $instance->key();

        if (preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $key) !== 1) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is not lowercase letters, digits and hyphens.");
        }

        if ($instance instanceof Dashboard && ($instance->table() !== [] || $instance->filters() !== [])) {
            throw new InvalidArgumentException("The dashboard [{$class}] cannot be registered: it declares table() columns or filters(), but a dashboard's \$filters hold its filters form (filtersForm()). Show a table in a widget.");
        }

        if ($key === Dashboard::KEY) {
            if (! $instance instanceof Dashboard) {
                throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is the panels' dashboard. Extend ".Dashboard::class.' to replace a panel\'s dashboard, or give the page another key.');
            }

            if ($instance->permission() !== null || $instance->cluster() !== null) {
                throw new InvalidArgumentException("The dashboard [{$class}] cannot be registered: a panel's dashboard opens to every user of the panel at its root, so it declares no permission() and no cluster(). Give it another key to make it a second dashboard.");
            }

            $current = $this->dashboards[$panel] ?? null;

            if ($current === $class) {
                throw new InvalidArgumentException("The dashboard [{$class}] cannot be registered in the panel [{$panel}]: it is its dashboard already. Add it once.");
            }

            if ($current !== null) {
                throw new InvalidArgumentException("The dashboard [{$class}] cannot be registered in the panel [{$panel}]: its dashboard is already {$current}.");
            }

            $this->dashboards[$panel] = $instance::class;

            return $this;
        }

        if ($page instanceof PageEntry && $page->key !== $key) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its entry's key [{$page->key}] is not the page's key [{$key}].");
        }

        $taken = $this->find($key);

        if ($taken !== null && $taken->class === $class && ! $own) {
            // the same class for the same panel twice is refused, as another class under the key is
            if (in_array($panel, $this->panels[$key] ?? [], true)) {
                throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is already the page {$taken->class} in the panel [{$panel}].");
            }

            $this->panels[$key][] = $panel;

            return $this;
        }

        if ($taken !== null) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is already the page {$taken->class}.");
        }

        $owner = $this->own[$key] ?? null;

        if ($owner !== null && $class !== $owner['class']) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is Hata's own page {$owner['class']}.");
        }

        if ($owner !== null && $page instanceof PageEntry && $page->permission !== $owner['permission']) {
            throw self::ownPermissionLocked($key);
        }

        // Hata's own page of one of its own sections (`media`) shares the section's segment with the section's routes
        $ownSection = ($own || $owner !== null) && in_array($key, self::RESERVED, true);

        if (! $ownSection && in_array($key, self::takenSegments(), true)) {
            throw new InvalidArgumentException($panel === 'admin'
                ? "The page [{$class}] cannot be registered: its key [{$key}] is the first segment of the admin's own pages."
                : "The page [{$class}] cannot be registered in the panel [{$panel}]: its key [{$key}] is taken by an admin section, and a page's key is the same in every panel.");
        }

        if (isset($this->ownClusters[$key])) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is Hata's own cluster {$this->ownClusters[$key]}.");
        }

        if (isset(self::OWN_TARGET_KEYS[$key])) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is ".self::OWN_TARGET_KEYS[$key].'.');
        }

        if (isset($this->clusterKeys[$key])) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is already the cluster {$this->clusterKeys[$key]}.");
        }

        $slug = $instance->slug();

        if (preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $slug) !== 1) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its slug [{$slug}] is not lowercase letters, digits and hyphens.");
        }

        $clusterClass = $page instanceof PageEntry ? ($page->cluster === null ? null : $page->cluster::class) : $instance->cluster();

        if ($owner !== null && $page instanceof PageEntry && $clusterClass !== $owner['cluster']) {
            throw self::ownClusterLocked($key);
        }

        $cluster = $clusterClass === null ? null : $this->clusterOf($clusterClass, "The page [{$class}] cannot be registered", $page instanceof PageEntry ? $page->cluster : null);

        if ($cluster !== null && $cluster->key() === $key) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is the key of its own cluster {$clusterClass}. Give the page or the cluster another key.");
        }

        if ($cluster !== null) {
            foreach ($this->pagesOf($cluster->key()) as $sibling) {
                if ($sibling->page->slug() === $slug) {
                    throw new InvalidArgumentException("The page [{$class}] cannot be registered: its slug [{$slug}] is already the page {$sibling->class} in the cluster [{$cluster->key()}].");
                }
            }
        }

        $permission = $instance->permission();
        // Hata's own pages use the permissions Hata declares (`config/internal/permissions.php`), such as `media.view`
        $ownsPermission = ! $own && $owner === null && $permission === "{$key}.view";

        if ($ownsPermission && array_key_exists($key, $this->permissions->groups())) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its permission [{$permission}] belongs to the permission group [{$key}] of another part of the admin. Give the page another key.");
        }

        $declaredTable = array_values($instance->table());
        $grid = ContentGrid::for($instance);
        $layout = Component::layoutOf($declaredTable, $grid !== null, "The page [{$class}]");
        $table = Component::flatten($declaredTable);
        $declaredFilters = array_values($instance->filters());

        if ($instance->declaresRecords()) {
            self::ensureArrayTableFits($class, $instance, $table, $declaredFilters);
        } elseif ($table !== [] && ! isset($instance::$model)) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: it declares table() but neither \$model nor records().");
        }

        // compiled before the page is added, so a column or filter that cannot be drawn refuses the page whole
        $columns = [];
        $filters = [];

        foreach ($table as $index => $column) {
            $columns[] = $column->toTableColumn($instance, ($index + 1) * 10);
        }

        foreach ($declaredFilters as $index => $filter) {
            $filters[] = $filter->toTableFilter($instance, ($index + 1) * 10);
        }

        // the page's actions as each request compiles them (`Page::placementActions()`): a mistake refuses the page now
        foreach (['record' => $instance->recordActions(), 'toolbar' => $instance->toolbarActions(), 'header' => $instance->getHeaderActions(), 'form' => $instance->getFormActions()] as $placement => $map) {
            // the form's built-in Save; closures are not run here (they change it per request)
            ActionList::check($placement === 'form' ? ['save'] : [], $map, $placement, "the page [{$key}]");
        }

        parent::add($page instanceof PageEntry ? $page : new PageEntry($key, $class, $instance, $permission, $instance->navigationSort(), $cluster));

        $this->panels[$key] = [$panel];

        if ($cluster !== null) {
            $this->clusterKeys[$cluster->key()] = $cluster::class;
        }

        if ($own) {
            $this->own[$key] = ['class' => $class, 'permission' => $permission, 'cluster' => $clusterClass];
        }

        if ($ownsPermission) {
            $this->permissions->register($key, ['view'], $instance->translationGroup('permissions'));
        }

        if ($layout !== null) {
            $this->layouts[$key] = $layout;
        } else {
            unset($this->layouts[$key]);
        }

        foreach ($columns as $column) {
            Hata::columns($instance->target())->add($column);
        }

        foreach ($filters as $filter) {
            Hata::filters($instance->target())->add($filter);
        }

        return $this;
    }

    /**
     * A page whose table shows array records (`records()`) has no query: its `$model`, when set, is a `Record`
     * subclass, and it takes no relation filter, no count and no related column.
     *
     * @param  class-string<Page>  $class
     * @param  list<Column>  $columns
     * @param  list<Filter>  $filters
     *
     * @throws InvalidArgumentException
     */
    private static function ensureArrayTableFits(string $class, Page $page, array $columns, array $filters): void
    {
        $refuse = fn (string $part): InvalidArgumentException => new InvalidArgumentException("The page [{$class}] cannot be registered: its table shows records(), which has no query, so it cannot take {$part}.");

        if (isset($page::$model) && ! is_a($page::$model, Record::class, true)) {
            throw $refuse('the model ['.$page::$model.'] (an array table\'s $model is a subclass of '.Record::class.')');
        }

        foreach ($filters as $filter) {
            if ($filter->isRelation()) {
                throw $refuse("the relation filter [{$filter->name}]");
            }
        }

        foreach ($columns as $column) {
            if ($column->isCount()) {
                throw $refuse("the count column [{$column->name}]");
            }

            if ($column->isRelated()) {
                throw $refuse("the related column [{$column->name}]");
            }
        }
    }

    /**
     * The first segments a page may not take: Hata's own sections and those of every other admin route registered
     * so far (a module's), the pages' own routes left out.
     *
     * @return list<string>
     */
    public static function takenSegments(): array
    {
        $routes = Route::getRoutes();

        // A cached route list (`route:cache`) is the list a build already checked: every page, cluster and resource
        // registered against it while `route:cache` ran, so a clash failed there. Reading it would make every Route
        // anew on each `getRoutes()` for nothing; Hata's own sections are all a registry needs to refuse now.
        if ($routes instanceof CompiledRouteCollection) {
            return self::RESERVED;
        }

        $prefix = trim((string) config('hata.panel.path'), '/').'/';
        self::$taken ??= new WeakMap;
        $known = self::$taken[$routes] ?? null;

        // Read once per route list: every page, cluster and clustered resource asks while it registers (some 30 times
        // a request); a list being built is read again when it has grown or the admin path changed.
        $count = $routes instanceof Countable ? count($routes) : count($routes->getRoutes());

        if ($known !== null && $known[0] === $count && $known[1] === $prefix) {
            return $known[2];
        }

        $segments = self::RESERVED;

        foreach ($routes->getRoutes() as $route) {
            $name = (string) $route->getName();

            // a cluster's own routes (its redirect, its resources' pages: the route default `cluster`) sit at its key
            if (! str_starts_with($name, 'admin.') || str_starts_with($name, 'admin.pages.') || str_starts_with($name, 'admin.clusters.') || isset($route->defaults['cluster'])) {
                continue;
            }

            $uri = trim($route->uri(), '/').'/';

            if (str_starts_with($uri, $prefix) && $uri !== $prefix) {
                $segments[] = explode('/', substr($uri, strlen($prefix)))[0];
            }
        }

        $segments = array_values(array_unique($segments));
        self::$taken[$routes] = [$count, $prefix, $segments];

        return $segments;
    }
}
