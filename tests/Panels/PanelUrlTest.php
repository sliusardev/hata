<?php

use App\Hata\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use Hata\Hata;
use Hata\Pages\Pages;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use Tests\Fixtures\Resources\MachineResource;

it('builds a resource\'s address in the first panel it appears in when no panel is current', function () {
    $resources = app(Resources::class);

    expect(Hata::currentPanel())->toBeNull()
        ->and($resources->get('orders')->getUrl())->toEndWith('/partners/orders')
        ->and($resources->get('orders')->getUrl('edit', ['record' => 5]))->toEndWith('/partners/orders/5/edit')
        ->and($resources->get('machines')->getUrl())->toEndWith('/admin/resources/machines')
        ->and($resources->get('orders')->panel()->getId())->toBe('partners');
});

it('builds it in the current panel when the resource appears there', function () {
    app(CurrentPanel::class)->set(Hata::panel('partners'));
    $resources = app(Resources::class);

    expect($resources->get('machines')->getUrl())->toEndWith('/partners/machines')
        ->and($resources->get('machines')->routeName('index'))->toBe('partners.resources.index')
        // a resource the current panel does not list keeps its own panel
        ->and($resources->get('makers')->getUrl())->toEndWith('/admin/resources/makers')
        ->and($resources->get('users')->getUrl())->toEndWith('/admin/users');
});

it('builds it in the panel given', function () {
    app(CurrentPanel::class)->set(Hata::panel('partners'));
    $machines = app(Resources::class)->get('machines');

    expect($machines->getUrl(panel: Hata::panel('admin')))->toEndWith('/admin/resources/machines')
        ->and($machines->hasPage('edit', Hata::panel('admin')))->toBeTrue()
        ->and(app(Resources::class)->get('orders')->hasPage('index', Hata::panel('admin')))->toBeFalse();
});

it('refuses a resource that appears in no panel', function () {
    expect(fn () => (new OrderResource)->panel())->not->toThrow(LogicException::class)
        ->and(fn () => (new class extends MachineResource {})->panel())->toThrow(LogicException::class, 'appears in no panel');
});

it('builds the edit links of the partner list in the partner panel', function () {
    seedRolesAndPermissions();
    $order = Order::query()->create(['title' => 'First order']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/partners/orders')->assertOk()->assertSee('/partners/orders/'.$order->getKey().'/edit', false);
});

it('registers the appearances again into registries built anew, and only then', function () {
    $panels = app(Panels::class);
    $panels->all();

    // as Tests\TestCase does when it narrows the content types
    foreach ([PermissionRegistry::class, Resources::class, Pages::class] as $class) {
        app()->forgetInstance($class);
    }

    expect(app(Resources::class)->find('orders'))->toBeNull();

    $panels->all();

    expect(app(Resources::class)->panelsOf('orders'))->toBe(['partners'])
        ->and(app(Pages::class)->panelsOf('stats'))->toBe(['partners'])
        ->and(app(Resources::class)->panelsOf('machines'))->toBe(['admin', 'partners']);
});
