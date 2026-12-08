<?php

use App\Models\User;
use Hata\Hata;
use Hata\Livewire\Admin\Concerns\WithRecordTable;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Resources\Tables\Column;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Testing\AssertsListQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\Maker;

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

    public function label(): string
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
        $columns = [Column::make('name')->sortable(), Column::count('machines')];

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
        ->and($page->label())->toBe('Reports')
        ->and($page->icon())->toBe('document-chart-bar')
        ->and($page->menuGroup())->toBe('data')
        ->and($page->menuOrder())->toBe(100)
        ->and($page->menuParent())->toBeNull()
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

test('a page is refused at registration when it is not usable', function (string $class, string $message) {
    expect(fn () => Hata::pages()->add($class))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not a page' => [PagesTestPlainComponent::class, 'is not a subclass of '.Page::class],
    'not a class' => ['NoSuchPage', 'is not a subclass of '.Page::class],
    'a key of other characters' => [PagesTestBadKeyPage::class, 'key [Bad_Key] is not lowercase letters, digits and hyphens'],
    'a key another page has' => [PagesTestSecondReportsPage::class, 'key [reports] is already the page '.ReportsPage::class],
    'a key of the admin\'s own section' => [PagesTestUsersPage::class, 'key [users] is the first segment of the admin\'s own pages'],
    'a key of the resources\' section' => [PagesTestResourcesPage::class, 'key [resources] is the first segment of the admin\'s own pages'],
]);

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
        if (str_starts_with((string) $route->getName(), 'admin.') && ! str_starts_with((string) $route->getName(), 'admin.pages.')) {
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
        return [Column::make('maker_id')->sortable(), Column::make('total')];
    }

    public function query(Builder $query): Builder
    {
        return $query->select('maker_id')->selectRaw('sum(power) as total')->whereNotNull('maker_id')->groupBy('maker_id');
    }

    public function defaultSort(): array
    {
        return ['maker_id', 'asc'];
    }
}

test('a page whose query is grouped draws its table, in both directions of its sort', function () {
    actingAsPageUser([]);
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
