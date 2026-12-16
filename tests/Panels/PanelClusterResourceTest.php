<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Tests\Fixtures\Pages\Clusters\StockReportPage;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Panels\YardPanelProvider;
use Tests\Fixtures\Resources\FleetResource;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\OfficeResource;
use Tests\TestCase;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * The fleet in the reports cluster of the admin (beside the stock report) and of the yard panel (beside the sales
 * report).
 */
function withYardFleet(TestCase $case, Closure $test): void
{
    withBootConfig($case, [
        'hata.panels' => [AdminPanelProvider::class, PartnerPanelProvider::class, YardPanelProvider::class],
        'hata.resources' => [MakerResource::class, MachineResource::class, OfficeResource::class, FleetResource::class],
        'hata.pages' => [StockReportPage::class, CompanyPage::class],
    ], $test);
}

function yardTag(string $html, string $attribute): string
{
    return preg_match('/<[a-z]+[^>]*'.preg_quote($attribute, '/').'[^>]*>/', $html, $match) === 1 ? $match[0] : '';
}

it('names and serves a clustered resource\'s pages under the cluster in each panel it appears in', function () {
    withYardFleet($this, function () {
        $fleet = app(Resources::class)->get('fleet');
        $yard = app(Panels::class)->get('yard');

        expect(route('yard.reports.fleet.index', absolute: false))->toBe('/yard/reports/fleet')
            ->and(route('yard.reports.fleet.create', absolute: false))->toBe('/yard/reports/fleet/create')
            ->and(route('yard.reports.fleet.edit', ['record' => 3], absolute: false))->toBe('/yard/reports/fleet/3/edit')
            ->and(route('yard.clusters.reports', absolute: false))->toBe('/yard/reports')
            ->and(route('admin.reports.fleet.index', absolute: false))->toBe('/admin/reports/fleet')
            ->and($fleet->routeName('index', $yard))->toBe('yard.reports.fleet.index')
            ->and($fleet->getUrl(panel: $yard))->toBe(url('/yard/reports/fleet'))
            ->and(app(Resources::class)->panelsOf($fleet))->toBe(['admin', 'yard']);

        test()->actingAs(User::factory()->withRole('super-admin')->create());

        test()->get('/yard/reports/fleet')->assertOk();
        test()->get('/yard/reports/fleet/create')->assertOk();
        test()->get('/yard/fleet')->assertNotFound();
    });
});

it('draws in each panel only the cluster\'s tabs that appear in it, and redirects to the first of them', function () {
    withYardFleet($this, function () {
        test()->actingAs(User::factory()->withRole('super-admin')->create());

        $yard = test()->get('/yard/reports/fleet')->assertOk()
            ->assertSee('data-test="cluster-tab-resources.fleet"', false)
            ->assertSee('data-test="cluster-tab-sales-report"', false)
            ->assertDontSee('data-test="cluster-tab-stock-report"', false)
            ->getContent();

        expect(yardTag($yard, 'data-test="cluster-tab-resources.fleet"'))->toContain('href="'.url('/yard/reports/fleet').'"')
            ->and(yardTag($yard, 'wire:key="nav-reports"'))->toContain('data-current="');

        test()->get('/admin/reports/fleet')->assertOk()
            ->assertSee('data-test="cluster-tab-resources.fleet"', false)
            ->assertSee('data-test="cluster-tab-stock-report"', false)
            ->assertDontSee('data-test="cluster-tab-sales-report"', false);

        // the sales report (10) comes before the fleet (15) in the yard; the fleet before the stock report (20) in the admin
        test()->get('/yard/reports')->assertRedirect(url('/yard/reports/sales'));
        test()->get('/admin/reports')->assertRedirect(url('/admin/reports/fleet'));
    });
});
