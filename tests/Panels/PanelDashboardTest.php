<?php

use App\Models\User;
use Hata\Pages\Dashboard;
use Hata\Pages\Pages;
use Hata\Panels\AdminPanelProvider;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewFormPage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Pages\SiteDashboard;
use Tests\Fixtures\Panels\DashboardPartnerPanelProvider;
use Tests\Fixtures\Panels\PartnerDashboard;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('serves the dashboard of a second panel', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $html = $this->get('/partners')->assertOk()->getContent();

    // the page `dashboard` at the panel's root, with the panel's own widgets, none of the admin's
    expect(Route::getRoutes()->getByName('partners.dashboard')?->defaults['panel'] ?? null)->toBe('partners')
        ->and(Route::has('partners.pages.dashboard'))->toBeFalse()
        ->and($html)->toContain('data-test="page-dashboard"')
        ->and($html)->toContain('data-widget="partner-hello"')
        ->and($html)->toContain('Hello-Title');
});

it('keeps the second panel\'s dashboard in its panel on its Livewire requests', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    Livewire::withQueryParams([])->test(Dashboard::class, ['panelId' => 'partners'])
        ->assertOk()
        ->assertSet('panelId', 'partners')
        ->call('$refresh')
        ->assertOk()
        ->assertSee('data-widget="partner-hello"', false);

    // an admin user who may not enter the partner panel is refused there
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    Livewire::test(Dashboard::class, ['panelId' => 'partners'])->assertForbidden();
});

it('lets a second panel replace its own dashboard and leaves the admin\'s Hata\'s', function () {
    withBootConfig($this, ['hata.panels' => [AdminPanelProvider::class, DashboardPartnerPanelProvider::class]], function () {
        expect(app(Pages::class)->dashboardFor('partners'))->toBe(PartnerDashboard::class)
            ->and(app(Pages::class)->dashboardFor('admin'))->toBe(Dashboard::class);

        test()->actingAs(User::factory()->create(['email' => 'ann@partner.test']));
        test()->get('/partners')->assertOk()->assertSee('Partner board');

        test()->actingAs(User::factory()->withRole('super-admin')->create());
        test()->get('/admin')->assertOk()->assertDontSee('Partner board')->assertSee(__('hata::navigation.dashboard'));
    });
});

it('serves two panels two dashboards of their own', function () {
    withBootConfig($this, [
        'hata.panels' => [AdminPanelProvider::class, DashboardPartnerPanelProvider::class],
        'hata.pages' => [ReportsPage::class, CompanyPage::class, OwnViewFormPage::class, SiteDashboard::class],
    ], function () {
        expect(app(Pages::class)->dashboardFor('admin'))->toBe(SiteDashboard::class)
            ->and(app(Pages::class)->dashboardFor('partners'))->toBe(PartnerDashboard::class);

        test()->actingAs(User::factory()->withRole('super-admin')->create());
        test()->get('/admin')->assertOk()->assertSee('data-test="dashboard-filters"', false)->assertDontSee('Partner board');

        test()->actingAs(User::factory()->create(['email' => 'ann@partner.test']));
        test()->get('/partners')->assertOk()->assertSee('Partner board')->assertDontSee('data-test="dashboard-filters"', false);
    });
});
