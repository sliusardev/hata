<?php

namespace Hata\Pages;

use Closure;
use Hata\Hata;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\Layout\Component;
use Hata\Tables\Columns\Layout\Stack;
use Hata\Tables\ContentGrid;
use Hata\Tables\Filters\Filter;
use Hata\Tables\Record;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The site's and its modules' pages (`Hata\Pages\Page` subclasses), by key: those listed in `config/hata.php` →
 * `pages` are added when the singleton is built, before any provider boots, and a module adds its own with
 * `Hata::pages()->add(ReportsPage::class)` in its provider's `boot()`. Each page gets the route `<admin>/<key>`
 * (registered by routes/admin.php once every provider has booted), a menu item and, with the default
 * `permission()`, the permission group `<key>` with the action `view`, labelled by the site's `hata_permissions` lines.
 * Its `table()` columns, `filters()` and `recordActions()` are compiled into the list registries under `pages.<key>`
 * (as a resource's are under `resources.<key>`; the actions ordered from 200 in declaration order), so a module adds,
 * changes or removes them with `Hata::columns('pages.<key>')`, `Hata::filters(...)` and `Hata::rowActions(...)`, and
 * the page's table reads them from there. A page whose table shows array records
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
 * Hata's own pages (`OWN`: the Themes page) are added when the singleton is built, before the config's, so a site's
 * page cannot take their keys; a site or a module may remove them or change their menu entry, never their permission
 * (`modify()` refuses a change of it at once).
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
    public const array RESERVED = ['content', 'blocks', 'media', 'users', 'roles', 'settings', 'maintenance', 'resources'];

    /**
     * Hata's own pages, by key, added before the site's (HataServiceProvider).
     *
     * @var array<string, class-string<Page>>
     */
    public const array OWN = ['themes' => ThemesPage::class];

    /**
     * The card layouts of the pages whose `table()` arranges its columns with layout components, by key.
     *
     * @var array<string, Stack>
     */
    private array $layouts = [];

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
     * As `Registry::modify()`; a change of the permission of one of Hata's own pages is refused at once (the change is
     * tried on the entry as it stands): its permission is what guards its routes and actions.
     *
     * @param  Closure(PageEntry): PageEntry  $change
     *
     * @throws InvalidArgumentException when the change gives one of Hata's own pages another permission
     */
    public function modify(string $key, Closure $change): static
    {
        $entry = isset(self::OWN[$key]) ? $this->find($key) : null;

        if ($entry !== null && $entry->class === self::OWN[$key]) {
            $changed = $change($entry);

            if ($changed->permission !== $entry->permission) {
                throw new InvalidArgumentException("The permission of Hata's own page [{$key}] cannot be changed.");
            }
        }

        return parent::modify($key, $change);
    }

    public function describe(Entry $entry): string
    {
        return "[{$entry->class}] at route [{$entry->route()}] in group [{$entry->page->navigationGroup()}]";
    }

    /**
     * Adds a page by its class (or an entry built for one), and registers its default permission.
     *
     * @param  PageEntry|class-string<Page>  $page
     *
     * @throws InvalidArgumentException when the page cannot be registered
     */
    public function add(Entry|string $page): static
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

        if ($page instanceof PageEntry && $page->key !== $key) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its entry's key [{$page->key}] is not the page's key [{$key}].");
        }

        $taken = $this->find($key);

        if ($taken !== null) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is already the page {$taken->class}.");
        }

        if (in_array($key, self::takenSegments(), true)) {
            throw new InvalidArgumentException("The page [{$class}] cannot be registered: its key [{$key}] is the first segment of the admin's own pages.");
        }

        $permission = $instance->permission();
        $ownsPermission = $permission === "{$key}.view";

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

        $actions = [];

        foreach (array_values($instance->recordActions()) as $index => $action) {
            $actions[] = $action->toRowAction($instance, 200 + $index * 10);
        }

        parent::add($page instanceof PageEntry ? $page : new PageEntry($key, $class, $instance, $permission, $instance->navigationSort()));

        if ($ownsPermission) {
            $this->permissions->register($key, ['view'], 'hata_permissions');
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

        foreach ($actions as $action) {
            Hata::rowActions($instance->target())->add($action);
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
        $segments = self::RESERVED;
        $prefix = trim((string) config('hata.panel.path'), '/').'/';

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'admin.') || str_starts_with($name, 'admin.pages.')) {
                continue;
            }

            $uri = trim($route->uri(), '/').'/';

            if (str_starts_with($uri, $prefix) && $uri !== $prefix) {
                $segments[] = explode('/', substr($uri, strlen($prefix)))[0];
            }
        }

        return array_values(array_unique($segments));
    }
}
