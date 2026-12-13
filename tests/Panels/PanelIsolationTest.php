<?php

use App\Hata\Pages\StatsPage;
use App\Models\User;
use Hata\Hata;
use Hata\Pages\Pages;
use Hata\Panels\CurrentPanel;
use Hata\Panels\PanelRoutes;
use Hata\Support\Admin\AdminMenuItem;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    seedRolesAndPermissions();
});

/**
 * The keys of the menu items the user sees in the panel, groups flattened.
 *
 * @return list<string>
 */
function panelMenuKeys(string $panel, User $user): array
{
    app(CurrentPanel::class)->set(Hata::panel($panel));
    $keys = [];

    foreach (Hata::panel($panel)->menu()->for($user) as $group) {
        array_push($keys, ...array_map(fn (AdminMenuItem $item): string => $item->key, $group['items']));
    }

    return $keys;
}

it('keeps the admin\'s resource routes to the admin\'s resources', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/admin/resources/orders')->assertNotFound();
    $this->get('/admin/resources/makers')->assertOk();
    $this->get('/partners/makers')->assertNotFound();
    $this->get('/partners/orders')->assertOk();

    expect(Route::has('partners.users.index'))->toBeFalse()
        ->and(Route::has('admin.users.index'))->toBeTrue();
});

it('keeps each panel\'s menu to its own resources and pages', function () {
    $admin = User::factory()->withRole('super-admin')->create();

    $adminMenu = panelMenuKeys('admin', $admin);
    $partnerMenu = panelMenuKeys('partners', $admin);

    expect($adminMenu)->toContain('resources.makers')
        ->not->toContain('resources.orders')
        ->not->toContain('pages.stats')
        ->and($partnerMenu)->toContain('resources.orders', 'pages.stats')
        ->not->toContain('users')
        ->not->toContain('media')
        ->not->toContain('resources.makers');
});

it('gives a resource listed by both panels its routes and menu items in both', function () {
    $user = User::factory()->withRole('super-admin')->create();
    $this->actingAs($user);

    $this->get('/admin/resources/machines')->assertOk();
    $this->get('/partners/machines')->assertOk();

    expect(panelMenuKeys('admin', $user))->toContain('resources.machines')
        ->and(panelMenuKeys('partners', $user))->toContain('resources.machines');
});

it('refuses a page of another panel whose key is a resource key of the panel', function () {
    app(Pages::class)->add(OrdersKeyPage::class, 'partners');

    expect(fn () => app(PanelRoutes::class)->register(Hata::panel('partners')))
        ->toThrow(InvalidArgumentException::class, 'is the key of a resource of the panel');
});

/**
 * A page whose key is the key of the partner panel's orders.
 */
class OrdersKeyPage extends StatsPage
{
    public function key(): string
    {
        return 'orders';
    }
}
