<?php

use App\Models\User;
use Hata\Content\BlocksResource;
use Hata\Hata;
use Hata\Livewire\Admin\Concerns\WithRecordTable;
use Hata\Livewire\Admin\Maintenance\MaintenanceActionsPage;
use Hata\Livewire\Admin\Media\MediaLibraryPage;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Pages\Page;
use Hata\Pages\PageEntry;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\Lists\SortColumn;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilter;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\Columns\Column;
use Hata\Tables\Columns\TextColumn;
use Hata\Testing\AssertsListQueries;
use Hata\Themes\ThemePreview;
use Illuminate\Container\Container;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\ResourcesReadingPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;
use Tests\TestCase;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function reportedMachine(string $name, array $attributes = []): Machine
{
    $machine = new Machine;
    $machine->forceFill(['name' => $name, 'power' => 10, ...$attributes])->save();

    return $machine;
}

function reportedMaker(string $name): Maker
{
    $maker = new Maker;
    $maker->forceFill(['name' => $name])->save();

    return $maker;
}

/**
 * @param  list<string>  $permissions
 */
function actingAsPageUser(array $permissions): User
{
    $user = User::factory()->withPermissions(['admin.access', ...$permissions])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * The page header's outline: each element of `data-test="page-header"` as its tag and classes, without text, so two
 * headers compare by structure and look.
 *
 * @return list<string>
 */
function pageHeaderOutline(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $header = (new DOMXPath($document))->query('//*[@data-test="page-header"]')->item(0);

    expect($header)->not->toBeNull();

    $outline = [];
    $walk = function (DOMElement $element, int $depth) use (&$walk, &$outline): void {
        if ($element->hasAttribute('data-test') && $element->getAttribute('data-test') !== 'page-header') {
            return; // the page's own actions
        }

        $outline[] = str_repeat(' ', $depth).$element->tagName.'.'.$element->getAttribute('class');

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $walk($child, $depth + 1);
            }
        }
    };
    $walk($header, 0);

    return $outline;
}

/**
 * A page that every user of the admin may open (`permission()` is null), with a view of its own.
 */
class PagesTestOpenPage extends Page
{
    public function key(): string
    {
        return 'open-notes';
    }

    public function title(): string
    {
        return 'Open notes';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__, 2).'/fixtures/views/pages/open-notes.blade.php');
    }
}

/**
 * A page kept out of the menu (`shouldRegisterNavigation()`), with the open notes' view.
 */
class PagesTestHiddenPage extends Page
{
    public function key(): string
    {
        return 'hidden-notes';
    }

    public function title(): string
    {
        return 'Hidden notes';
    }

    public function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__, 2).'/fixtures/views/pages/open-notes.blade.php');
    }
}

/**
 * A page whose menu item is current on other routes too (`navigationActiveRoutes()`), with a label of its own.
 */
class PagesTestActiveRoutesPage extends Page
{
    public function key(): string
    {
        return 'tracked-notes';
    }

    public function title(): string
    {
        return 'Tracked notes';
    }

    public function navigationLabel(): string
    {
        return 'Tracked';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function navigationActiveRoutes(): array
    {
        return ['admin.tracked.*'];
    }

    public function render(): View
    {
        return view()->file(dirname(__DIR__, 2).'/fixtures/views/pages/open-notes.blade.php');
    }
}

/**
 * A site's page under the key of Hata's media library.
 */
class PagesTestMediaPage extends Page
{
    public function key(): string
    {
        return 'media';
    }
}

/**
 * A page with a view of its own: the shared header and table over a query of its own.
 */
class PagesTestMakersOverviewPage extends Page
{
    public function permission(): ?string
    {
        return null;
    }

    public function render(): View
    {
        $columns = [TextColumn::make('name')->sortable(), TextColumn::make('machines_count')->counts('machines')->sortable()];

        return view()->file(dirname(__DIR__, 2).'/fixtures/views/pages/makers-overview.blade.php', [
            'columns' => $columns,
            'records' => $this->tableRecords(Maker::query()->where('name', 'like', 'A%'), $columns, 10),
        ]);
    }

    public function tableDefaultSort(): ?array
    {
        return ['name', 'asc'];
    }
}

class PagesTestPlainComponent extends Component
{
    public function render(): string
    {
        return '<div></div>';
    }
}

class PagesTestContentKeyPage extends Page
{
    public function key(): string
    {
        return 'pages';
    }
}

class PagesTestBadKeyPage extends Page
{
    public function key(): string
    {
        return 'Bad_Key';
    }
}

class PagesTestUsersPage extends Page
{
    public function key(): string
    {
        return 'users';
    }
}

class PagesTestResourcesPage extends Page
{
    public function key(): string
    {
        return 'resources';
    }
}

class PagesTestThemesPage extends Page
{
    public function key(): string
    {
        return 'themes';
    }
}

/**
 * A module that takes Hata's own Themes page out of its admin.
 */
class PagesTestWithoutThemesProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('themes');
    }
}

class PagesTestMaintenancePage extends Page
{
    public function key(): string
    {
        return 'maintenance-actions';
    }
}

/**
 * A module that takes Hata's own Maintenance page out of its admin.
 */
class PagesTestWithoutMaintenanceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('maintenance-actions');
    }
}

class PagesTestSecondReportsPage extends Page
{
    public function key(): string
    {
        return 'reports';
    }
}

test('the page is declared with the methods and defaults of a resource', function () {
    $page = new ReportsPage;

    expect($page->key())->toBe('reports')
        ->and($page->title())->toBe('Reports')
        ->and($page->navigationIcon())->toBe('document-chart-bar')
        ->and($page->navigationGroup())->toBe('data')
        ->and($page->navigationSort())->toBe(100)
        ->and($page->navigationParentItem())->toBeNull()
        ->and($page->permission())->toBe('reports.view')
        ->and($page->perPage())->toBe(25)
        ->and((new PagesTestMakersOverviewPage)->key())->toBe('pages-test-makers-overview');
});

test('the page answers at its key for a user with its permission, and not without it', function () {
    actingAsPageUser(['reports.view']);

    $response = $this->get('/admin/reports')
        ->assertOk()
        ->assertSeeHtml('data-test="page-reports"');

    expect($response->getContent())->toMatch('#<title>\s*Reports - #')
        ->and(route('admin.pages.reports'))->toEndWith('/admin/reports');

    actingAsPageUser([]);

    $this->get('/admin/reports')->assertForbidden();
});

test('the page is refused to a user without its permission, on its first load and on every update', function () {
    actingAsPageUser([]);

    Livewire::test(ReportsPage::class)->assertForbidden();

    $user = actingAsPageUser(['reports.view']);
    $page = Livewire::test(ReportsPage::class)->assertOk();

    $user->revokePermissionTo('reports.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->unsetRelation('permissions');

    $page->call('sortBy', 'power')->assertForbidden();
});

test('the first click on the column of the default sort flips its direction', function () {
    actingAsPageUser(['reports.view']);
    reportedMachine('Beta');
    reportedMachine('Alpha');

    Livewire::test(ReportsPage::class)
        ->assertSeeInOrder(['Alpha', 'Beta'])
        ->call('sortBy', 'name')
        ->assertSet('sort', 'name')
        ->assertSet('dir', 'desc')
        ->assertSeeInOrder(['Beta', 'Alpha'])
        ->call('sortBy', 'name')
        ->assertSet('dir', 'asc')
        ->assertSeeInOrder(['Alpha', 'Beta']);
});

test('the sidebar lists the page under Data only for a user with its permission', function () {
    $menu = app(AdminMenu::class);
    $withPermission = actingAsPageUser(['reports.view']);
    $item = collect($menu->for($withPermission)['data']['items'] ?? [])->firstWhere('key', 'pages.reports');

    expect($item)->not->toBeNull()
        ->and($item->route)->toBe('admin.pages.reports')
        ->and($item->icon)->toBe('document-chart-bar')
        ->and(__($item->label))->toBe('Reports');

    $this->get('/admin/reports')->assertSeeHtml('href="/admin/reports"');

    $without = actingAsPageUser([]);

    expect(collect($menu->for($without)['data']['items'] ?? [])->pluck('key'))->not->toContain('pages.reports');
});

test('its permission is registered with the site\'s labels', function () {
    $permissions = app(PermissionRegistry::class);

    expect($permissions->has('reports.view'))->toBeTrue()
        ->and($permissions->groups()['reports'])->toBe(['reports.view'])
        ->and($permissions->groupLabel('reports'))->toBe('Reports')
        ->and($permissions->permissionLabel('reports.view'))->toBe('View reports');
});

test('a page without a permission opens for any user of the admin and registers no permission', function () {
    Hata::pages()->add(PagesTestOpenPage::class);
    Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])->prefix('admin')
        ->group(fn () => Route::livewire('open-notes', PagesTestOpenPage::class)->name('admin.pages.open-notes'));
    Route::getRoutes()->refreshNameLookups();

    $user = actingAsPageUser([]);

    $this->get('/admin/open-notes')->assertOk()->assertSee('Notes for everyone');

    expect(app(PermissionRegistry::class)->groups())->not->toHaveKey('open-notes')
        ->and(collect(app(AdminMenu::class)->for($user)['data']['items'])->pluck('key'))->toContain('pages.open-notes');

    $this->actingAs(User::factory()->create());

    $this->get('/admin/open-notes')->assertForbidden();
});

test('a page kept out of the menu has no item, while its route and permission stay', function () {
    Hata::pages()->add(PagesTestHiddenPage::class);
    Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])->prefix('admin')
        ->group(fn () => Route::livewire('hidden-notes', PagesTestHiddenPage::class)->name('admin.pages.hidden-notes'));
    Route::getRoutes()->refreshNameLookups();

    $user = actingAsPageUser(['hidden-notes.view']);

    expect(collect(app(AdminMenu::class)->for($user)['data']['items'] ?? [])->pluck('key'))->not->toContain('pages.hidden-notes')
        ->and(app(PermissionRegistry::class)->has('hidden-notes.view'))->toBeTrue();

    $this->get('/admin/hidden-notes')->assertOk()->assertSee('Notes for everyone');

    actingAsPageUser([]);

    $this->get('/admin/hidden-notes')->assertForbidden();
});

test('a page\'s menu item is current on the routes it names and takes its own label', function () {
    Hata::pages()->add(PagesTestActiveRoutesPage::class);
    Route::middleware(['web', 'auth', 'verified', 'can:admin.access'])->prefix('admin')->group(function () {
        Route::livewire('tracked-notes', PagesTestActiveRoutesPage::class)->name('admin.pages.tracked-notes');
        Route::get('tracked-elsewhere', fn () => 'elsewhere')->name('admin.tracked.elsewhere');
    });
    Route::getRoutes()->refreshNameLookups();

    $user = actingAsPageUser([]);
    $item = collect(app(AdminMenu::class)->for($user)['data']['items'] ?? [])->firstWhere('key', 'pages.tracked-notes');

    expect($item)->not->toBeNull()
        ->and($item->label)->toBe('Tracked')
        ->and($item->activePattern)->toBe('admin.pages.tracked-notes|admin.pages.tracked-notes.*|admin.tracked.*');

    $this->get('/admin/tracked-elsewhere');

    expect($item->isCurrent())->toBeTrue();
});

test('Hata\'s media library is its own page at the media section\'s segment, and a site\'s page cannot take it', function () {
    $media = Hata::pages()->find('media');

    expect($media?->class)->toBe(MediaLibraryPage::class)
        ->and($media?->route())->toBe('admin.pages.media')
        ->and($media?->url())->toBe(url('/admin/media'))
        ->and($media?->permission)->toBe('media.view')
        ->and(app(PermissionRegistry::class)->groups()['media'])->toBe(['media.view', 'media.upload', 'media.edit', 'media.delete'])
        ->and(fn () => Hata::pages()->add(PagesTestMediaPage::class))->toThrow(InvalidArgumentException::class, 'key [media] is already the page '.MediaLibraryPage::class);
});

test('a page is refused at registration when it is not usable', function (string $class, string $message) {
    expect(fn () => Hata::pages()->add($class))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not a page' => [PagesTestPlainComponent::class, 'is not a subclass of '.Page::class],
    'not a class' => ['NoSuchPage', 'is not a subclass of '.Page::class],
    'a key of other characters' => [PagesTestBadKeyPage::class, 'key [Bad_Key] is not lowercase letters, digits and hyphens'],
    'a key another page has' => [PagesTestSecondReportsPage::class, 'key [reports] is already the page '.ReportsPage::class],
    'a key of the admin\'s own section' => [PagesTestUsersPage::class, 'key [users] is the first segment of the admin\'s own pages'],
    'a key of the resources\' section' => [PagesTestResourcesPage::class, 'key [resources] is the first segment of the admin\'s own pages'],
    'the key of Hata\'s own page' => [PagesTestThemesPage::class, 'key [themes] is already the page '.ThemesPage::class],
    'the key of Hata\'s own Maintenance page' => [PagesTestMaintenancePage::class, 'key [maintenance-actions] is already the page '.MaintenanceActionsPage::class],
]);

test('Hata\'s own pages are registered before the site\'s, so a page of the config cannot take their key', function () {
    config(['hata.pages' => [PagesTestThemesPage::class]]);
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);
    app()->forgetInstance(Pages::class);

    expect(fn () => app(Pages::class))
        ->toThrow(InvalidArgumentException::class, 'key [themes] is already the page '.ThemesPage::class);
});

test('Hata\'s own pages are in the registry, at their route', function () {
    $themes = Hata::pages()->find('themes');

    expect($themes?->class)->toBe(ThemesPage::class)
        ->and($themes?->permission)->toBe('themes.manage')
        ->and($themes?->route())->toBe('admin.pages.themes')
        ->and(route('admin.pages.themes', absolute: false))->toBe('/admin/themes');
});

test('the Maintenance page is Hata\'s own page, at its route, with its permission locked', function () {
    $maintenance = Hata::pages()->find('maintenance-actions');

    expect($maintenance?->class)->toBe(MaintenanceActionsPage::class)
        ->and($maintenance?->permission)->toBe('maintenance.run')
        ->and($maintenance?->route())->toBe('admin.pages.maintenance-actions')
        ->and(route('admin.pages.maintenance-actions', absolute: false))->toBe('/admin/maintenance/actions')
        ->and(route('admin.pages.maintenance-actions.run', absolute: false))->toBe('/admin/maintenance/run');

    expect(fn () => Hata::pages()->modify('maintenance-actions', fn ($entry) => $entry->with(permission: 'settings.edit')))
        ->toThrow(InvalidArgumentException::class, 'The permission of Hata\'s own page [maintenance-actions] cannot be changed.');
});

test('a removed own page cannot come back with another permission, nor its key go to another page', function () {
    Hata::pages()->remove('themes')->remove('maintenance-actions');

    expect(fn () => Hata::pages()->add(new PageEntry('themes', ThemesPage::class, app(ThemesPage::class), 'settings.edit')))
        ->toThrow(InvalidArgumentException::class, 'The permission of Hata\'s own page [themes] cannot be changed.');

    expect(fn () => Hata::pages()->add(PagesTestThemesPage::class))
        ->toThrow(InvalidArgumentException::class, 'its key [themes] is Hata\'s own page '.ThemesPage::class);

    expect(fn () => Hata::pages()->add(PagesTestMaintenancePage::class))
        ->toThrow(InvalidArgumentException::class, 'its key [maintenance-actions] is Hata\'s own page '.MaintenanceActionsPage::class);
});

test('keeps the run route when a module removes the Actions page: its route goes, the run and log routes stay', function () {
    $maintainer = User::factory()->withRole('super-admin')->create();
    $pdo = DB::connection()->getPdo();

    TestCase::$moduleProviders = [PagesTestWithoutMaintenanceProvider::class];

    try {
        $app = $this->createApplication();
        $app['db']->connection()->setPdo($pdo);
        $app['router']->getRoutes()->refreshNameLookups();

        expect($app->make(Pages::class)->has('maintenance-actions'))->toBeFalse()
            ->and($app['router']->has('admin.pages.maintenance-actions'))->toBeFalse()
            ->and($app['router']->has('admin.pages.maintenance-actions.run'))->toBeTrue()
            ->and($app['router']->has('admin.pages.maintenance-logs.chunk'))->toBeTrue()
            ->and(collect($app->make(AdminMenu::class)->for($maintainer)['administration']['items'] ?? [])->pluck('key')->all())->not->toContain('pages.maintenance-actions');
    } finally {
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});

test('without the Maintenance Actions page a run goes back to the page that posted, not to a missing route', function () {
    $maintainer = User::factory()->withRole('super-admin')->create();
    $pdo = DB::connection()->getPdo();
    $original = $this->app;

    TestCase::$moduleProviders = [PagesTestWithoutMaintenanceProvider::class];

    try {
        $this->app = $this->createApplication();
        $this->app['db']->connection()->setPdo($pdo);
        $this->app['router']->getRoutes()->refreshNameLookups();

        expect($this->app['router']->has('admin.pages.maintenance-actions'))->toBeFalse();

        $this->actingAs($maintainer)
            ->from('/admin/reports')
            ->post(route('admin.pages.maintenance-actions.run'), ['action' => 'seed', 'seeder' => 'NoSuchSeeder'])
            ->assertRedirect('/admin/reports');
    } finally {
        $this->app = $original;
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});

test('the permission of Hata\'s own page cannot be changed, its other parts can', function () {
    expect(fn () => Hata::pages()->modify('themes', fn ($entry) => $entry->with(permission: null)))
        ->toThrow(InvalidArgumentException::class, 'The permission of Hata\'s own page [themes] cannot be changed.');

    expect(fn () => Hata::pages()->modify('themes', fn ($entry) => $entry->with(permission: 'settings.edit')))
        ->toThrow(InvalidArgumentException::class, 'The permission of Hata\'s own page [themes] cannot be changed.');

    Hata::pages()->modify('themes', fn ($entry) => $entry->with(order: 5));

    expect(Hata::pages()->find('themes')?->order)->toBe(5)
        ->and(Hata::pages()->find('themes')?->permission)->toBe('themes.manage');
});

test('a change of Positions that keeps its closure is accepted, another closure is refused', function () {
    $permission = Hata::pages()->find('block-positions')?->permission;

    Hata::pages()->modify('block-positions', fn ($entry) => $entry->with(order: 40));

    expect(Hata::pages()->find('block-positions')?->order)->toBe(40)
        ->and(Hata::pages()->find('block-positions')?->permission)->toBe($permission)->toBeInstanceOf(Closure::class)
        ->and(fn () => Hata::pages()->modify('block-positions', fn ($entry) => $entry->with(permission: fn (): bool => true)))
        ->toThrow(InvalidArgumentException::class, 'The permission of Hata\'s own page [block-positions] cannot be changed.');
});

test('a module may remove Hata\'s own page: its route goes, the preview\'s Stop stays for the public strip', function () {
    seedRolesAndPermissions();
    $manager = User::factory()->withPermissions(['admin.access', 'themes.manage'])->create();
    $pdo = DB::connection()->getPdo();

    TestCase::$moduleProviders = [PagesTestWithoutThemesProvider::class];

    try {
        // A second application, booted with the module's provider after Hata's, over this test's database.
        $app = $this->createApplication();
        $app['db']->connection()->setPdo($pdo);
        $app['router']->getRoutes()->refreshNameLookups();

        expect($app->make(Pages::class)->has('themes'))->toBeFalse()
            ->and($app['router']->has('admin.pages.themes'))->toBeFalse()
            ->and($app['router']->has('admin.pages.themes.preview.stop'))->toBeTrue()
            ->and($app['router']->has('admin.pages.themes.settings'))->toBeTrue()
            ->and(collect($app->make(AdminMenu::class)->for($manager)['administration']['items'] ?? [])->pluck('key')->all())->not->toContain('pages.themes');

        // the strip over a previewed public page: Stop, and no Activate, the page it opens being gone
        $session = $app['session']->driver();
        $session->start();
        $session->put(ThemePreview::SESSION_KEY, 'full');
        $request = Request::create('/');
        $request->cookies->set((string) $app['config']->get('session.cookie'), 'a-session');
        $request->setLaravelSession($session);
        $app->instance('request', $request);
        $app['auth']->guard()->setUser($manager);

        $strip = $app['view']->make('hata::partials.site.theme-preview-strip')->render();

        expect($strip)->toContain('data-test="theme-preview-strip"')
            ->toContain('action="'.$app['url']->route('admin.pages.themes.preview.stop').'"')
            ->not->toContain('data-test="theme-preview-activate"');
    } finally {
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});

test('a page whose default permission is another part\'s group is refused', function () {
    $page = new class extends Page
    {
        public function key(): string
        {
            return 'makers';
        }
    };

    expect(fn () => Hata::pages()->add($page::class))
        ->toThrow(InvalidArgumentException::class, 'its permission [makers.view] belongs to the permission group [makers]');
});

test('a page that reads the resources while it registers meets the registries being built, in either order', function (string $first) {
    config(['hata.pages' => [ResourcesReadingPage::class]]);

    // A fresh boot: All blocks (a resource in a cluster) asks for the pages while they are built, and the page asks
    // for the resources while they are built; each meets the other's registry, never a second build of its own.
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);
    app()->forgetInstance(Pages::class);
    app()->forgetInstance(Resources::class);

    app($first);

    expect(Hata::pages()->find('resources-reading')?->class)->toBe(ResourcesReadingPage::class)
        ->and(Hata::resources()->get('blocks'))->toBeInstanceOf(BlocksResource::class)
        ->and(Hata::pages())->toBe(app(Pages::class))
        ->and(Hata::resources())->toBe(app(Resources::class));
})->with(['the pages first' => [Pages::class], 'the resources first' => [Resources::class]]);

test('a page listed in the config under a content type\'s key is refused when the registry is built', function () {
    config(['hata.pages' => [PagesTestContentKeyPage::class]]);

    // A fresh boot: nothing has built the content types yet when the pages are built.
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);
    app()->forgetInstance(Pages::class);

    expect(fn () => app(Pages::class))
        ->toThrow(InvalidArgumentException::class, 'its permission [pages.view] belongs to the permission group [pages] of another part of the admin');
});

test('every first segment of the admin\'s own routes is refused as a key', function () {
    $segments = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        // a cluster's pages and resources live under the cluster's key, which the registry holds itself
        if (str_starts_with((string) $route->getName(), 'admin.') && ! str_starts_with((string) $route->getName(), 'admin.pages.') && ! str_starts_with((string) $route->getName(), 'admin.clusters.') && ! isset($route->defaults['cluster'])) {
            $segments[] = explode('/', Str::after(trim($route->uri(), '/'), 'admin'), 3)[1] ?? '';
        }
    }

    expect(array_diff(array_unique(array_filter($segments)), Pages::RESERVED))->toBe([]);
});

test('the registry holds the page by its key', function () {
    $pages = Hata::pages();

    expect($pages->find('reports')?->class)->toBe(ReportsPage::class)
        ->and($pages->find('reports')?->page)->toBeInstanceOf(ReportsPage::class)
        ->and(array_map(fn ($entry) => $entry->key, $pages->all()))->toContain('reports');
});

test('compiles a page\'s columns and filters under pages.<key>', function () {
    $keys = fn (array $entries): array => array_map(fn (TableColumn|TableFilter $entry): string => $entry->key, $entries);

    expect($keys(app(TableColumns::class)->resolve('pages.reports')->all()))->toBe(['name', 'maker.name', 'power', 'featured'])
        ->and($keys(app(TableFilters::class)->resolve('pages.reports')->all()))->toBe(['featured', 'maker']);
});

test('lets a module add a column to a page table', function () {
    actingAsPageUser(['reports.view']);
    reportedMachine('Lathe');
    Hata::columns('pages.reports')->add(new TableColumn('origin', 'Origin of it', fn (): string => 'Made in UA', order: 15));

    Livewire::test(ReportsPage::class)
        ->assertSeeInOrder(['Machine', 'Origin of it', 'Maker'])
        ->assertSee('Made in UA');
});

test('the table draws its columns over the page\'s query, labelled by the site', function () {
    actingAsPageUser(['reports.view']);
    $maker = reportedMaker('Acme');
    reportedMachine('Lathe', ['maker_id' => $maker->id, 'power' => 30, 'featured' => true]);
    reportedMachine('Drill', ['power' => 5]);
    reportedMachine('Unpowered', ['power' => null]);

    $html = Livewire::test(ReportsPage::class)->html();

    expect($html)->toContain('Machine')
        ->toContain('Maker')
        ->toContain('Power')
        ->toContain('Lathe')
        ->toContain('Acme')
        ->toContain('Drill')
        ->toContain('2 records')
        ->not->toContain('Unpowered')
        ->toContain('wire:click="sortBy(\'name\')"')
        ->not->toContain('wire:click="sortBy(\'maker.name\')"');
});

test('the table is sorted by its default sort, then by a sortable column in both directions', function () {
    actingAsPageUser(['reports.view']);
    reportedMachine('Beta', ['power' => 20]);
    reportedMachine('Alpha', ['power' => 30]);
    reportedMachine('Gamma', ['power' => 10]);

    Livewire::test(ReportsPage::class)
        ->assertSeeInOrder(['Alpha', 'Beta', 'Gamma'])
        ->call('sortBy', 'power')
        ->assertSet('sort', 'power')
        ->assertSet('dir', 'asc')
        ->assertSeeInOrder(['Gamma', 'Beta', 'Alpha'])
        ->call('sortBy', 'power')
        ->assertSet('dir', 'desc')
        ->assertSeeInOrder(['Alpha', 'Beta', 'Gamma']);

    Livewire::withQueryParams(['sort' => 'name', 'dir' => 'desc'])->test(ReportsPage::class)
        ->assertSeeInOrder(['Gamma', 'Beta', 'Alpha']);
});

test('the table breaks ties on its sort by the key, in the sort\'s direction', function () {
    actingAsPageUser(['reports.view']);
    reportedMachine('Beta', ['power' => 20]);

    $orders = function (Closure $render): string {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $render();

        // without the grammar's quotes, the same on SQLite, MySQL and PostgreSQL
        $select = collect(DB::getQueryLog())->pluck('query')
            ->map(fn (string $sql): string => str_replace(['"', '`'], '', $sql))
            ->first(fn (string $sql): bool => str_contains($sql, 'from fixture_machines') && str_contains($sql, 'limit'));

        return Str::after((string) $select, 'order by ');
    };

    expect($orders(fn () => Livewire::test(ReportsPage::class)))->toStartWith('fixture_machines.name asc, fixture_machines.id asc')
        ->and($orders(fn () => Livewire::withQueryParams(['sort' => 'power', 'dir' => 'desc'])->test(ReportsPage::class)))
        ->toStartWith('fixture_machines.power desc, fixture_machines.id desc');
});

/**
 * The SQL of the page query `tableRecords()` runs for `$query`, sorted by name or in its own order, without the
 * grammar's quotes.
 *
 * @param  Builder<Machine>  $query
 */
function pagesTestTableSql(Builder $query, bool $sorted = true): string
{
    $table = new class
    {
        use WithRecordTable;
    };

    DB::flushQueryLog();
    DB::enableQueryLog();
    $table->tableRecords($query, [], 25, $sorted ? ['name', 'asc'] : null);

    return (string) collect(DB::getQueryLog())->pluck('query')
        ->map(fn (string $sql): string => str_replace(['"', '`'], '', $sql))
        ->first(fn (string $sql): bool => str_contains($sql, 'limit'));
}

test('the table leaves the key out of the order of a query it could not be added to', function (Closure $query) {
    reportedMachine('Beta', ['power' => 20]);

    // a union's order names its result's columns, unqualified, so it is drawn in its own order
    expect(pagesTestTableSql($query(), sorted: $query()->getQuery()->unions === null))->not->toContain('fixture_machines.id');
})->with([
    'grouped' => fn () => Machine::query()->select('name')->selectRaw('count(*) as machines')->groupBy('name'),
    'distinct' => fn () => Machine::query()->select('name')->distinct(),
    'a union' => fn () => Machine::query()->select('name')->union(Machine::query()->select('name')),
    'a select list without the key' => fn () => Machine::query()->select(['name', 'power']),
]);

test('the table keeps the key in the order of a query whose select list holds it', function (Closure $query) {
    reportedMachine('Beta', ['power' => 20]);

    expect(pagesTestTableSql($query()))->toContain('order by fixture_machines.name asc, fixture_machines.id asc');
})->with([
    'every column' => fn () => Machine::query(),
    'the key' => fn () => Machine::query()->select(['id', 'name']),
    'the qualified key' => fn () => Machine::query()->select(['fixture_machines.id', 'name']),
    'the table\'s columns and a count' => fn () => Machine::query()->withCount('specs'),
]);

class PagesTestPowerByMakerPage extends Page
{
    public static string $model = Machine::class;

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('maker_id')->sortable(), TextColumn::make('total')];
    }

    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->select('maker_id')->selectRaw('sum(power) as total')->whereNotNull('maker_id')->groupBy('maker_id');
    }

    public function defaultSort(): array
    {
        return ['maker_id', 'asc'];
    }
}

test('a page whose query is grouped draws its table, in both directions of its sort', function () {
    actingAsPageUser([]);
    Hata::pages()->add(PagesTestPowerByMakerPage::class);
    $acme = reportedMaker('Acme');
    $bolt = reportedMaker('Bolt');
    reportedMachine('Lathe', ['maker_id' => $acme->id, 'power' => 7]);
    reportedMachine('Drill', ['maker_id' => $acme->id, 'power' => 5]);
    reportedMachine('Press', ['maker_id' => $bolt->id, 'power' => 40]);

    Livewire::test(PagesTestPowerByMakerPage::class)
        ->assertOk()
        ->assertSee('2 records')
        ->assertSeeInOrder(['12', '40'])
        ->call('sortBy', 'maker_id')
        ->assertOk()
        ->assertSeeInOrder(['40', '12']);
});

/**
 * The month of `created_at` as `YYYY-MM`, on SQLite, MySQL and PostgreSQL.
 */
function pagesTestMonthSql(): string
{
    return match (DB::connection()->getDriverName()) {
        'mysql', 'mariadb' => "date_format(created_at, '%Y-%m')",
        'pgsql' => "to_char(created_at, 'YYYY-MM')",
        default => "strftime('%Y-%m', created_at)",
    };
}

/**
 * Machines counted by month and by their model (as `status`), each column an alias of the grouped query.
 */
class PagesTestMonthlyPage extends Page
{
    public static string $model = Machine::class;

    /** @var array{0: string, 1: 'asc'|'desc'}|null */
    public static ?array $defaultOrder = null;

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('month')->sortable(), TextColumn::make('status'), TextColumn::make('total')->sortable()];
    }

    public function getEloquentQuery(): Builder
    {
        $month = pagesTestMonthSql();

        return parent::getEloquentQuery()->selectRaw("{$month} as month")->selectRaw('model as status')->selectRaw('count(*) as total')->groupByRaw("{$month}, model");
    }

    public function defaultSort(): array
    {
        return static::$defaultOrder ?? parent::defaultSort();
    }
}

/**
 * One machine of the model per count, made in the month.
 */
function pagesTestMonthly(string $month, string $status, int $count): void
{
    foreach (range(1, $count) as $index) {
        reportedMachine("{$status} {$month} {$index}", ['model' => $status, 'created_at' => "{$month}-15 10:00:00"]);
    }
}

test('a page over a grouped query sorts by its aliases, by default and on a click', function () {
    actingAsPageUser([]);
    Hata::pages()->add(PagesTestMonthlyPage::class);
    PagesTestMonthlyPage::$defaultOrder = ['month', 'desc'];
    pagesTestMonthly('2026-09', 'new', 1);
    pagesTestMonthly('2026-10', 'new', 3);
    pagesTestMonthly('2026-11', 'done', 2);

    Livewire::test(PagesTestMonthlyPage::class)
        ->assertOk()
        ->assertSee('3 records')
        ->assertSeeInOrder(['2026-11', '2026-10', '2026-09'])
        ->call('sortBy', 'month')
        ->assertSet('dir', 'asc')
        ->assertSeeInOrder(['2026-09', '2026-10', '2026-11'])
        ->call('sortBy', 'total')
        ->assertSeeInOrder(['2026-09', '2026-11', '2026-10'])
        ->call('sortBy', 'total')
        ->assertSeeInOrder(['2026-10', '2026-11', '2026-09']);
});

test('a page over a grouped query leaves out a default sort it does not select', function () {
    actingAsPageUser([]);
    Hata::pages()->add(PagesTestMonthlyPage::class);
    PagesTestMonthlyPage::$defaultOrder = null;
    pagesTestMonthly('2026-09', 'new', 1);
    pagesTestMonthly('2026-10', 'done', 2);

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test(PagesTestMonthlyPage::class)
        ->assertOk()
        ->assertSee('2026-09')
        ->assertSee('2026-10');

    $page = collect(DB::getQueryLog())->pluck('query')
        ->map(fn (string $sql): string => str_replace(['"', '`'], '', $sql))
        ->first(fn (string $sql): bool => str_contains($sql, 'as month') && str_contains($sql, 'limit'));

    expect($page)->not->toContain('order by');
});

test('a sort names a column of the table qualified, and an alias or a bare raw select bare', function () {
    reportedMachine('Beta');
    $sql = function (Builder $query, string $name): string {
        $table = new class
        {
            use WithRecordTable;
        };
        $table->sort = $name;

        DB::flushQueryLog();
        DB::enableQueryLog();
        $table->tableRecords($query, [TextColumn::make($name)->sortable()]);

        return Str::after((string) collect(DB::getQueryLog())->pluck('query')
            ->map(fn (string $sql): string => str_replace(['"', '`'], '', $sql))
            ->first(fn (string $sql): bool => str_contains($sql, 'limit')), 'order by ');
    };

    expect($sql(Machine::query(), 'name'))->toStartWith('fixture_machines.name asc')
        ->and($sql(Machine::query()->select(['id', 'name']), 'name'))->toStartWith('fixture_machines.name asc')
        ->and($sql(Machine::query()->select(['id', 'name as title']), 'title'))->toStartWith('title asc')
        ->and($sql(Machine::query()->select('id')->selectRaw('upper(name) as name'), 'name'))->toStartWith('name asc')
        ->and($sql(Machine::query()->select('id')->selectRaw('name'), 'name'))->toStartWith('name asc');
});

/**
 * A table of the query with the default sort given, and the sort its header shows after it.
 *
 * @param  Builder<Machine>|Builder<Maker>  $query
 * @param  array{0: string, 1: string}  $defaultSort
 * @return array{0: list<string>, 1: array{0: string, 1: string}}
 */
function pagesTestDefaultSorted(Builder $query, array $defaultSort): array
{
    $table = new class
    {
        use WithRecordTable;
    };

    $names = $table->tableRecords($query, [], 25, $defaultSort)->pluck('name')->all();

    return [$names, $table->tableSort([], $defaultSort)];
}

test('a distinct or grouped query that selects every column of the table takes the default sort', function (Closure $query) {
    foreach (['Beta', 'Alpha', 'Gamma'] as $name) {
        $maker = reportedMaker($name);
        reportedMachine("{$name} lathe", ['maker_id' => $maker->id]);
        reportedMachine("{$name} drill", ['maker_id' => $maker->id]);
    }

    expect(pagesTestDefaultSorted($query(), ['name', 'asc']))->toBe([['Alpha', 'Beta', 'Gamma'], ['name', 'asc']])
        ->and(pagesTestDefaultSorted($query(), ['name', 'desc']))->toBe([['Gamma', 'Beta', 'Alpha'], ['name', 'desc']]);
})->with([
    // makers, not machines: PostgreSQL cannot compare the machines' json column for distinct
    'distinct over a join, the table\'s *' => fn () => Maker::query()->join('fixture_machines', 'fixture_machines.maker_id', '=', 'fixture_makers.id')->select('fixture_makers.*')->distinct(),
    'distinct, *' => fn () => Maker::query()->select('*')->whereHas('machines')->distinct(),
    'grouped by the key over a join, the table\'s *' => fn () => Maker::query()->join('fixture_machines', 'fixture_machines.maker_id', '=', 'fixture_makers.id')->select('fixture_makers.*')->groupBy('fixture_makers.id'),
]);

test('a column another table selects does not count as the model\'s, and the header shows no sort that was left out', function () {
    $acme = reportedMaker('Acme');
    reportedMachine('Beta', ['maker_id' => $acme->id]);
    $query = fn () => Machine::query()->join('fixture_makers', 'fixture_makers.id', '=', 'fixture_machines.maker_id')->select('fixture_makers.name')->distinct();

    expect(SortColumn::fitsDefault($query(), 'name'))->toBeFalse()
        ->and(SortColumn::fitsDefault(Machine::query()->select('fixture_machines.name')->distinct(), 'name'))->toBeTrue()
        ->and(pagesTestTableSql($query()))->not->toContain('order by')
        ->and(pagesTestDefaultSorted($query(), ['name', 'asc']))->toBe([['Acme'], ['', 'asc']]);
});

test('a union is sorted by the bare names of its result', function () {
    reportedMachine('Beta');
    reportedMachine('Alpha');
    $maker = reportedMaker('Gamma');

    $table = new class
    {
        use WithRecordTable;
    };
    $table->sort = 'name';
    $table->dir = 'desc';
    $query = fn () => Machine::query()->select('name')->union(Maker::query()->select('name')->whereKey($maker->id));

    expect($table->tableRecords($query(), [TextColumn::make('name')->sortable()])->pluck('name')->all())->toBe(['Gamma', 'Beta', 'Alpha']);

    $table->sort = '';

    expect($table->tableRecords($query(), [TextColumn::make('name')->sortable()], 25, ['name', 'asc'])->pluck('name')->all())->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and($table->tableRecords($query(), [TextColumn::make('name')->sortable()], 25, ['id', 'asc'])->total())->toBe(3);
});

test('the table ignores a sort that is not a sortable column', function (string $sort) {
    actingAsPageUser(['reports.view']);
    reportedMachine('Beta', ['power' => 20]);
    reportedMachine('Alpha', ['power' => 30]);

    Livewire::withQueryParams(['sort' => $sort, 'dir' => 'desc'])->test(ReportsPage::class)
        ->assertOk()
        ->assertSeeInOrder(['Alpha', 'Beta']);

    Livewire::test(ReportsPage::class)->call('sortBy', $sort)->call('sortBy', $sort)->assertOk()->assertSeeInOrder(['Alpha', 'Beta']);
})->with(['a column of the table that is not sortable' => 'maker.name', 'a column of the model the table does not show' => 'search_index', 'a forged expression' => 'name; drop table users']);

test('the table\'s filters narrow it, and a forged value counts for nothing', function () {
    actingAsPageUser(['reports.view']);
    $acme = reportedMaker('Acme');
    reportedMachine('Lathe', ['maker_id' => $acme->id, 'featured' => true]);
    reportedMachine('Drill', ['featured' => false]);

    Livewire::test(ReportsPage::class)
        ->assertSeeHtml('data-test="list-filter-featured"')
        ->assertSeeHtml('data-test="list-filter-maker"')
        ->set('filters.featured', '1')
        ->assertSee('Lathe')
        ->assertDontSee('Drill')
        ->set('filters.featured', '')
        ->set('filters.maker', (string) $acme->id)
        ->assertSee('Lathe')
        ->assertDontSee('Drill')
        ->set('filters.maker', '999')
        ->assertSee('Lathe')
        ->assertSee('Drill');

    Livewire::test(ReportsPage::class)
        ->set('filters.featured', '1')
        ->set('filters.maker', (string) reportedMaker('Empty')->id)
        ->assertSeeHtml('data-test="list-empty"')
        ->assertSee('Clear filters')
        ->call('clearFilters')
        ->assertSee('Drill');
});

test('the table\'s queries do not grow with its rows', function () {
    actingAsPageUser(['reports.view']);
    $maker = reportedMaker('Acme');

    $this->assertListQueriesStable(
        function (int $count) use ($maker) {
            foreach (range(1, $count) as $ignored) {
                reportedMachine('Machine '.Str::random(6), ['maker_id' => $maker->id]);
            }
        },
        fn () => Livewire::test(ReportsPage::class)->html(),
    );
});

test('an empty table shows the empty state', function () {
    actingAsPageUser(['reports.view']);

    Livewire::test(ReportsPage::class)->assertSeeHtml('data-test="list-empty"')->assertSee('Nothing to show');
});

test('a page names its own empty state, a key or a text, and a search that finds nothing keeps Hata\'s', function () {
    actingAsPageUser(['reports.view']);
    ReportsPage::$emptyState = ['hata::blocks.list.empty_state.heading', 'Add a machine with a power.', 'cog'];

    try {
        Livewire::test(ReportsPage::class)
            ->assertSee('No blocks yet')
            ->assertSee('Add a machine with a power.')
            ->assertSeeHtml('data-flux-icon')
            ->assertDontSee('Nothing to show')
            ->set('filters.featured', '1')
            ->assertSee(__('hata::resources.list.no_results.title'))
            ->assertDontSee('Add a machine with a power.');
    } finally {
        ReportsPage::$emptyState = null;
    }
});

test('an empty state whose text names a group of lines is printed as written', function () {
    actingAsPageUser(['reports.view']);
    ReportsPage::$emptyState = ['hata::blocks.positions.where', null, null];

    try {
        Livewire::test(ReportsPage::class)->assertSee('hata::blocks.positions.where')->assertSee('There are no rows here yet.');
    } finally {
        ReportsPage::$emptyState = null;
    }
});

test('a page with a view of its own draws the shared header and table over any query', function () {
    actingAsPageUser([]);
    $acme = reportedMaker('Acme');
    reportedMaker('Bolt');
    reportedMaker('Atlas');
    reportedMachine('Lathe', ['maker_id' => $acme->id]);

    $html = Livewire::test(PagesTestMakersOverviewPage::class)
        ->assertSeeInOrder(['Acme', 'Atlas'])
        ->assertDontSee('Bolt')
        ->assertSeeHtml('data-test="makers-export"')
        ->call('sortBy', 'name')
        ->assertSet('dir', 'desc')
        ->assertSeeInOrder(['Atlas', 'Acme'])
        ->html();

    expect($html)->toContain('Machines')->toContain('Every maker with its machines');
});

test('a page draws the same header and table as a resource\'s list', function () {
    actingAsPageUser(['reports.view', 'makers.view', 'machines.view']);
    reportedMachine('Lathe');

    $page = $this->get('/admin/reports')->assertOk()->getContent();
    $list = $this->get('/admin/resources/machines')->assertOk()->getContent();

    expect(pageHeaderOutline($page))->toBe(pageHeaderOutline($list));

    $tableCard = fn (string $html): string => Str::before(Str::after($html, 'data-test="list-table"'), '<table');

    expect($tableCard($page))->toContain('rounded-xl border border-zinc-200 bg-white px-4 shadow-xs');
});

test('the resource forms draw the shared header, with the link back to the list', function () {
    actingAsPageUser(['machines.view', 'machines.create', 'machines.edit']);

    $this->get('/admin/resources/machines/create')->assertOk()
        ->assertSeeHtml('data-test="page-header"')
        ->assertSeeHtml('data-test="back-to-list"');
});

test('hata:admin lists the pages', function () {
    $this->artisan('hata:admin')
        ->expectsOutputToContain('['.ReportsPage::class.'] at route [admin.pages.reports] in group [data]')
        ->assertSuccessful();
});
