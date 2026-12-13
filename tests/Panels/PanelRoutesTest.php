<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('names the partner panel\'s routes under its id and serves them at its path', function () {
    expect(route('partners.dashboard'))->toEndWith('/partners')
        ->and(route('partners.resources.index', ['resource' => 'orders']))->toEndWith('/partners/orders')
        ->and(route('partners.resources.create', ['resource' => 'orders']))->toEndWith('/partners/orders/create')
        ->and(route('partners.resources.edit', ['resource' => 'orders', 'record' => 3]))->toEndWith('/partners/orders/3/edit')
        ->and(route('partners.pages.stats'))->toEndWith('/partners/stats')
        ->and(Route::getRoutes()->getByName('partners.pages.stats')?->defaults['panel'] ?? null)->toBe('partners');
});

it('sends a guest to sign in', function () {
    $this->get('/partners')->assertRedirect(route('login'));
    $this->get('/partners/orders')->assertRedirect(route('login'));
});

it('refuses a user the panel refuses', function () {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.test']));

    $this->get('/partners')->assertForbidden();
    $this->get('/partners/stats')->assertForbidden();

    PartnerPanelProvider::$allows = false;
    $this->actingAs(User::factory()->create(['email' => 'off@partner.test']));

    $this->get('/partners')->assertForbidden();
});

it('lets a partner in, with the partner menu', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    $this->get('/partners')
        ->assertOk()
        ->assertSee('/partners/stats', false)
        ->assertSee('Partner stats')
        ->assertDontSee('/admin/media', false);

    $this->get('/partners/stats')->assertOk()->assertSee('Orders this month');
});

it('lets a super admin into every panel', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/partners')->assertOk()->assertSee('/partners/orders', false);
    $this->get('/partners/orders')->assertOk();
    $this->get('/admin')->assertOk();
});
