<?php

use App\Models\User;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Page;
use Hata\Pages\PageEntry;
use Hata\Pages\SubNavigationPosition;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Tests\Fixtures\Pages\Clusters\ReportsCluster;
use Tests\Fixtures\Pages\Clusters\SalesReportPage;
use Tests\Fixtures\Pages\Clusters\StockReportPage;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * The site's reports become a cluster: the fixture `ReportsPage` (key `reports`) makes way for it.
 */
class ClusterNavigationReportsProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('reports')->add(SalesReportPage::class)->add(StockReportPage::class);
    }
}

/**
 * A cluster with its tabs at the side and a width of its own, and a page outside it to compare the cost with.
 */
class ClusterNavigationWideProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->add(ClusterNavigationFirstPage::class)->add(ClusterNavigationNarrowPage::class)->add(ClusterNavigationPlainPage::class);
    }
}

/**
 * Two pages at one address: a site's `modify()` moves a page into a cluster where its slug is taken.
 */
class ClusterNavigationClashProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()
            ->remove('reports')
            ->add(SalesReportPage::class)
            ->add(ClusterNavigationLooseSalesPage::class)
            ->modify('loose-sales', fn (PageEntry $entry): PageEntry => $entry->with(cluster: new ReportsCluster));
    }
}

class WideCluster extends Cluster
{
    public function title(): string
    {
        return 'Wide';
    }

    public function subNavigationPosition(): SubNavigationPosition
    {
        return SubNavigationPosition::Start;
    }

    public function maxContentWidth(): ?string
    {
        return '5xl';
    }

    public function contentAlignment(): ?string
    {
        return 'center';
    }
}

class ClusterNavigationPlainPage extends Page
{
    public function key(): string
    {
        return 'nav-plain';
    }

    public function title(): string
    {
        return 'Plain';
    }

    public function permission(): ?string
    {
        return null;
    }
}

class ClusterNavigationFirstPage extends ClusterNavigationPlainPage
{
    public function key(): string
    {
        return 'nav-first';
    }

    public function title(): string
    {
        return 'First';
    }

    public function cluster(): ?string
    {
        return WideCluster::class;
    }

    public function slug(): string
    {
        return 'first';
    }
}

class ClusterNavigationNarrowPage extends ClusterNavigationFirstPage
{
    public function key(): string
    {
        return 'nav-narrow';
    }

    public function title(): string
    {
        return 'Narrow';
    }

    public function slug(): string
    {
        return 'narrow';
    }

    public function navigationSort(): int
    {
        return 200;
    }

    public function maxContentWidth(): ?string
    {
        return '3xl';
    }
}

class ClusterNavigationLooseSalesPage extends Page
{
    public function key(): string
    {
        return 'loose-sales';
    }

    public function slug(): string
    {
        return 'sales';
    }
}

/**
 * The opening tag of the element that carries the attribute, or an empty string.
 */
function clusterTag(string $html, string $attribute): string
{
    return preg_match('/<[a-z]+[^>]*'.preg_quote($attribute, '/').'[^>]*>/', $html, $match) === 1 ? $match[0] : '';
}

it('shows one menu entry per cluster, current on every tab', function () {
    withClusterModules($this, [ClusterNavigationReportsProvider::class], function () {
        $items = collect(app(AdminMenu::class)->all())->keyBy(fn (AdminMenuItem $item): string => $item->key);
        $reports = $items->get('reports');

        expect($items->has('pages.sales-report'))->toBeFalse()
            ->and($items->has('pages.stock-report'))->toBeFalse()
            ->and($reports)->toBeInstanceOf(AdminMenuItem::class)
            ->and($reports?->label)->toBe('Reports')
            ->and($reports?->icon)->toBe('squares-2x2')
            ->and($reports?->group)->toBe('data')
            ->and($reports?->route)->toBe('admin.clusters.reports');

        test()->actingAs(User::factory()->withRole('super-admin')->create());

        foreach (['/admin/reports/stock', '/admin/reports/sales'] as $address) {
            $html = test()->get($address)->assertOk()->getContent();

            expect(clusterTag($html, 'wire:key="nav-reports"'))->toContain('data-current="');
        }

        // a user who may open none of its pages has no entry
        $none = User::factory()->withPermissions(['admin.access'])->create();

        expect(collect(app(AdminMenu::class)->for($none))->flatMap(fn (array $group) => $group['items'])->contains(fn (AdminMenuItem $item) => $item->key === 'reports'))->toBeFalse();
    });
});

it('draws only the tabs the user may open, and no bar for one', function () {
    withClusterModules($this, [ClusterNavigationReportsProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access', 'sales-report.view', 'stock-report.view'])->create());

        $html = test()->get('/admin/reports/stock')->assertOk()
            ->assertSee('data-test="cluster-tabs"', false)
            ->assertSeeInOrder(['data-test="cluster-tab-sales-report"', 'data-test="cluster-tab-stock-report"'], false)
            ->getContent();

        expect(clusterTag($html, 'data-test="cluster-tab-stock-report"'))->toContain('data-current="')
            ->and(clusterTag($html, 'data-test="cluster-tab-sales-report"'))->not->toContain('data-current="')
            ->and(clusterTag($html, 'data-test="cluster-tab-sales-report"'))->toContain('href="'.route('admin.pages.sales-report').'"')
            // a tab draws its page's navigationIcon()
            ->and(substr($html, strpos($html, 'data-test="cluster-tab-sales-report"'), 700))->toContain('<svg')
            // the header names the cluster above the page's title
            ->and($html)->toContain('data-test="page-cluster"');

        test()->actingAs(User::factory()->withPermissions(['admin.access', 'stock-report.view'])->create());

        test()->get('/admin/reports/stock')->assertOk()
            ->assertDontSee('data-test="cluster-tabs"', false)
            ->assertSee('data-test="page-cluster"', false);
        test()->get('/admin/reports/sales')->assertForbidden();
    });
});

it('draws the bar beside the page for Start', function () {
    withClusterModules($this, [ClusterNavigationWideProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        test()->get('/admin/wide/first')->assertOk()
            ->assertSee('data-cluster-position="start"', false)
            ->assertSee('data-tabs-vertical', false)
            ->assertSeeInOrder(['data-test="cluster-tab-nav-first"', 'data-test="cluster-tab-nav-narrow"', 'data-test="page-nav-first"'], false);
    });

    withClusterModules($this, [ClusterNavigationReportsProvider::class], function () {
        test()->actingAs(User::factory()->withRole('super-admin')->create());

        test()->get('/admin/reports/sales')->assertOk()
            ->assertSee('data-cluster-position="top"', false)
            ->assertDontSee('data-tabs-vertical', false);
    });
});

it('takes the width from the page, then the cluster', function () {
    withClusterModules($this, [ClusterNavigationWideProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        expect(clusterTag(test()->get('/admin/wide/first')->getContent(), 'data-test="page-nav-first"'))
            ->toContain('max-w-5xl')
            ->toContain('data-content-width-default="center"')
            ->and(clusterTag(test()->get('/admin/wide/narrow')->getContent(), 'data-test="page-nav-narrow"'))
            ->toContain('max-w-3xl')
            ->toContain('data-content-width-default="center"')
            // outside a cluster: the panel's
            ->and(clusterTag(test()->get('/admin/nav-plain')->getContent(), 'data-test="page-nav-plain"'))
            ->toContain('max-w-7xl')
            ->toContain('data-content-width-default="full"');
    });
});

it('builds the bar without a query', function () {
    withClusterModules($this, [ClusterNavigationWideProvider::class], function () {
        test()->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        // warm the permission cache and the views first
        test()->get('/admin/wide/first')->assertOk();
        test()->get('/admin/nav-plain')->assertOk();

        $count = function (string $address): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            test()->get($address)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($count('/admin/wide/first'))->toBe($count('/admin/nav-plain'));
    });
});

it('refuses two pages at one address', function () {
    expect(fn () => withClusterModules($this, [ClusterNavigationClashProvider::class], fn () => null))
        ->toThrow(InvalidArgumentException::class, 'The page ['.ClusterNavigationLooseSalesPage::class.'] cannot have its route: its address [reports/sales] is already the page ['.SalesReportPage::class.'].');
});
