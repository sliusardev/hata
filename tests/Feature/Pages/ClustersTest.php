<?php

use App\Models\User;
use Hata\Hata;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Pages\Cluster;
use Hata\Pages\Page;
use Hata\Pages\PageEntry;
use Hata\Pages\Pages;
use Hata\Pages\SubNavigationPosition;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Livewire;
use Tests\Fixtures\Pages\Clusters\ReportsCluster;
use Tests\Fixtures\Pages\Clusters\SalesReportPage;
use Tests\Fixtures\Pages\Clusters\StockReportPage;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\TestCase;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * Runs the test against a second application booted with the module providers after Hata's (so their pages get their
 * routes), over this test's database, and puts the first one back after.
 *
 * @param  list<class-string>  $providers
 */
function withClusterModules(TestCase $case, array $providers, Closure $test): void
{
    (function () use ($providers, $test): void {
        $original = $this->app;
        $pdo = DB::connection()->getPdo();

        TestCase::$moduleProviders = $providers;

        try {
            $this->app = $this->createApplication();
            $this->app['db']->connection()->setPdo($pdo);
            $this->app['router']->getRoutes()->refreshNameLookups();

            $test();
        } finally {
            $this->app = $original;
            TestCase::$moduleProviders = [];
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($original);
            Container::setInstance($original);
        }
    })->call($case);
}

/**
 * The site's reports become a cluster: the fixture `ReportsPage` (key `reports`) makes way for it.
 */
class ClustersTestReportsProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('reports')->add(SalesReportPage::class)->add(StockReportPage::class);
    }
}

/**
 * A module that adds a page of its own to the site's cluster.
 */
class ClustersTestModuleProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(ClustersTestForecastPage::class);
    }
}

class ClustersTestForecastPage extends Page
{
    public function title(): string
    {
        return 'Forecast';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function slug(): string
    {
        return 'forecast';
    }

    public function permission(): ?string
    {
        return null;
    }
}

class ClustersTestNotACluster {}

class ClustersTestNotAClusterPage extends Page
{
    public function cluster(): ?string
    {
        return ClustersTestNotACluster::class;
    }
}

class UsersCluster extends Cluster
{
    public function title(): string
    {
        return 'Users';
    }
}

class ClustersTestUsersPage extends Page
{
    public function key(): string
    {
        return 'people-list';
    }

    public function cluster(): ?string
    {
        return UsersCluster::class;
    }
}

class ClustersTestOtherReportsCluster extends Cluster
{
    public function key(): string
    {
        return 'reports';
    }

    public function title(): string
    {
        return 'Other reports';
    }
}

class ClustersTestOtherReportsPage extends Page
{
    public function key(): string
    {
        return 'other-report';
    }

    public function cluster(): ?string
    {
        return ClustersTestOtherReportsCluster::class;
    }
}

class ClustersTestSecondSalesPage extends Page
{
    public function key(): string
    {
        return 'second-sales';
    }

    public function cluster(): ?string
    {
        return ReportsCluster::class;
    }

    public function slug(): string
    {
        return 'sales';
    }
}

class ClustersTestBadSlugPage extends Page
{
    public function slug(): string
    {
        return 'Bad Slug';
    }
}

/**
 * A page whose key is the fixture cluster's.
 */
class ClustersTestReportsKeyPage extends Page
{
    public function key(): string
    {
        return 'reports';
    }
}

/**
 * Hata's own cluster, as `addOwnCluster()` locks one.
 */
class ToolsCluster extends Cluster
{
    public function title(): string
    {
        return 'Tools';
    }
}

class ClustersTestOtherToolsCluster extends Cluster
{
    public function key(): string
    {
        return 'tools';
    }

    public function title(): string
    {
        return 'Other tools';
    }
}

class ClustersTestOwnToolPage extends Page
{
    public function key(): string
    {
        return 'own-tool';
    }

    public function cluster(): ?string
    {
        return ToolsCluster::class;
    }

    public function permission(): ?string
    {
        return 'maintenance.run';
    }
}

class ClustersTestOtherToolsPage extends Page
{
    public function key(): string
    {
        return 'other-tools';
    }

    public function cluster(): ?string
    {
        return ClustersTestOtherToolsCluster::class;
    }
}

class ClustersTestToolsKeyPage extends Page
{
    public function key(): string
    {
        return 'tools';
    }
}

it('declares a cluster with Filament\'s names and defaults, and a page outside one', function () {
    $cluster = new ReportsCluster;

    expect($cluster->key())->toBe('reports')
        ->and($cluster->navigationIcon())->toBe('squares-2x2')
        ->and($cluster->navigationGroup())->toBe('data')
        ->and($cluster->navigationSort())->toBe(100)
        ->and($cluster->subNavigationPosition())->toBe(SubNavigationPosition::Top)
        ->and($cluster->maxContentWidth())->toBeNull()
        ->and($cluster->contentAlignment())->toBeNull();

    $page = Hata::pages()->find('company');

    expect($page?->cluster)->toBeNull()
        ->and($page?->page->slug())->toBe('company')
        ->and($page?->path())->toBe('company')
        ->and(Hata::pages()->clusters())->toBe([]);
});

it('serves a cluster page under the cluster segment and keeps its route name', function () {
    withClusterModules($this, [ClustersTestReportsProvider::class], function () {
        $pages = app(Pages::class);
        $sales = $pages->find('sales-report');

        expect($sales?->cluster)->toBeInstanceOf(ReportsCluster::class)
            ->and($sales?->path())->toBe('reports/sales')
            ->and(route('admin.pages.sales-report', absolute: false))->toBe('/admin/reports/sales')
            ->and(route('admin.pages.stock-report', absolute: false))->toBe('/admin/reports/stock')
            ->and(route('admin.clusters.reports', absolute: false))->toBe('/admin/reports')
            ->and(array_keys($pages->clusters()))->toBe(['reports'])
            ->and(array_map(fn (PageEntry $entry): string => $entry->key, $pages->pagesOf('reports')))->toBe(['sales-report', 'stock-report'])
            ->and($pages->pagesOf('nothing'))->toBe([]);

        test()->actingAs(User::factory()->withPermissions(['admin.access', 'sales-report.view'])->create());

        test()->get('/admin/reports/sales')->assertOk()->assertSee('Sales report');
        test()->get('/admin/reports/stock')->assertForbidden();
    });
});

it('redirects the cluster address to the first tab the user may open', function () {
    withClusterModules($this, [ClustersTestReportsProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'stock-report.view'])->create());
        test()->get('/admin/reports')->assertRedirect('/admin/reports/stock');

        test()->actingAs(User::factory()->withPermissions(['admin.access', 'sales-report.view', 'stock-report.view'])->create());
        test()->get('/admin/reports')->assertRedirect('/admin/reports/sales');

        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());
        test()->get('/admin/reports')->assertForbidden();
    });
});

it('refuses a cluster that is not a Cluster, a cluster key taken by a page or a reserved segment, and two pages with one slug', function () {
    expect(fn () => Hata::pages()->add(ClustersTestNotAClusterPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster ['.ClustersTestNotACluster::class.'] is not a subclass of '.Cluster::class)
        // the fixture ReportsPage holds the key `reports`
        ->and(fn () => Hata::pages()->add(SalesReportPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster\'s key [reports] is already the page Tests\Fixtures\Pages\ReportsPage')
        ->and(fn () => Hata::pages()->add(ClustersTestUsersPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster\'s key [users] is the first segment of the admin\'s own pages')
        ->and(fn () => Hata::pages()->add(ClustersTestBadSlugPage::class))
        ->toThrow(InvalidArgumentException::class, 'its slug [Bad Slug] is not lowercase letters, digits and hyphens');

    Hata::pages()->remove('reports')->add(SalesReportPage::class);

    expect(fn () => Hata::pages()->add(ClustersTestSecondSalesPage::class))
        ->toThrow(InvalidArgumentException::class, 'its slug [sales] is already the page '.SalesReportPage::class.' in the cluster [reports]')
        ->and(fn () => Hata::pages()->add(ClustersTestOtherReportsPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster\'s key [reports] is already the cluster '.ReportsCluster::class)
        ->and(fn () => Hata::pages()->add(ClustersTestReportsKeyPage::class))
        ->toThrow(InvalidArgumentException::class, 'its key [reports] is already the cluster '.ReportsCluster::class);
});

it('refuses moving Hata own pages between clusters and taking a Hata cluster key', function () {
    $pages = Hata::pages();
    $pages->addOwnCluster(ToolsCluster::class);

    expect(fn () => $pages->addOwnCluster(ClustersTestNotACluster::class))
        ->toThrow(InvalidArgumentException::class, 'is not a subclass of '.Cluster::class)
        ->and(fn () => $pages->add(ClustersTestOtherToolsPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster\'s key [tools] is Hata\'s own cluster '.ToolsCluster::class)
        ->and(fn () => $pages->add(ClustersTestToolsKeyPage::class))
        ->toThrow(InvalidArgumentException::class, 'its key [tools] is Hata\'s own cluster '.ToolsCluster::class);

    $pages->addOwn(ClustersTestOwnToolPage::class);

    expect($pages->find('own-tool')?->path())->toBe('tools/own-tool')
        ->and(fn () => $pages->modify('own-tool', fn (PageEntry $entry) => $entry->with(cluster: null)))
        ->toThrow(InvalidArgumentException::class, 'The cluster of Hata\'s own page [own-tool] cannot be changed.')
        ->and(fn () => $pages->modify('own-tool', fn (PageEntry $entry) => $entry->with(cluster: new ToolsCluster)))
        ->not->toThrow(InvalidArgumentException::class)
        ->and(fn () => $pages->modify('themes', fn (PageEntry $entry) => $entry->with(cluster: new ToolsCluster)))
        ->toThrow(InvalidArgumentException::class, 'The cluster of Hata\'s own page [themes] cannot be changed.');

    // the key stays Hata's after its pages are removed
    $pages->remove('own-tool');

    $pages->remove('themes');

    expect(fn () => $pages->add(ClustersTestOtherToolsPage::class))
        ->toThrow(InvalidArgumentException::class, 'its cluster\'s key [tools] is Hata\'s own cluster '.ToolsCluster::class)
        ->and(fn () => $pages->add(new PageEntry('themes', ThemesPage::class, app(ThemesPage::class), 'themes.manage', 100, new ToolsCluster)))
        ->toThrow(InvalidArgumentException::class, 'The cluster of Hata\'s own page [themes] cannot be changed.');
});

it('lets a module add a page to another cluster', function () {
    withClusterModules($this, [ClustersTestReportsProvider::class, ClustersTestModuleProvider::class], function () {
        expect(route('admin.pages.clusters-test-forecast', absolute: false))->toBe('/admin/reports/forecast')
            ->and(app(PermissionRegistry::class)->groups())->not->toHaveKey('clusters-test-forecast');

        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        // the only tab every user of the admin may open
        test()->get('/admin/reports')->assertRedirect('/admin/reports/forecast');
        test()->get('/admin/reports/forecast')->assertOk()->assertSee('Forecast');
    });
});

it('refuses the browser cluster() and slug(), the page\'s declaration', function (string $method) {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'company.view'])->create());

    expect(fn () => Livewire::test(CompanyPage::class)->call($method))
        ->toThrow(MethodNotFoundException::class);
})->with(['cluster', 'slug']);
