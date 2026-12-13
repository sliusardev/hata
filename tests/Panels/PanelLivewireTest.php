<?php

use App\Hata\Pages\StatsPage;
use App\Hata\Panels\PartnerPanelProvider;
use App\Models\Order;
use App\Models\User;
use Hata\Hata;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->user = User::factory()->withRole('super-admin')->create(['email' => 'boss@partner.test']);
});

/**
 * The partner list of orders, mounted as the partner route mounts it (`ServePanel:partners` sets the current panel).
 */
function partnerOrders(): Testable
{
    app(CurrentPanel::class)->set(Hata::panel('partners'));

    return Livewire::test('hata::admin.resources.index', ['resource' => 'orders']);
}

it('mounts a resource list in its panel', function () {
    $this->actingAs($this->user);

    expect(partnerOrders()->get('panelId'))->toBe('partners');
});

it('re-checks the panel on every request of the component', function () {
    Order::query()->create(['title' => 'First']);
    $this->actingAs(User::factory()->withPermissions(['orders.view'])->create(['email' => 'cy@partner.test']));
    $list = partnerOrders()->assertOk()->assertSee('First');

    PartnerPanelProvider::$allows = false;

    $list->call('sortBy', 'title')->assertForbidden();
});

it('refuses to move the component into another panel', function () {
    $this->actingAs($this->user);

    expect(fn () => partnerOrders()->set('panelId', 'admin'))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('mounts a page in its panel and refuses a user the panel refuses', function () {
    $this->actingAs(User::factory()->create(['email' => 'dee@example.test']));
    app(CurrentPanel::class)->set(Hata::panel('partners'));

    Livewire::test(StatsPage::class)->assertForbidden();
});

it('lists a resource\'s records only in the panels that list it', function () {
    $this->actingAs($this->user);

    // the admin's list of the orders: not a resource of the admin
    Livewire::test('hata::admin.resources.index', ['resource' => 'orders'])->assertNotFound();
});

it('answers 404 for a panel that is gone (a stale snapshot)', function () {
    $this->actingAs($this->user);
    app(CurrentPanel::class)->set((new Panel)->id('gone')->path('gone'));

    Livewire::test('hata::admin.resources.index', ['resource' => 'orders'])->assertNotFound();
});

it('re-checks the panel on a real update request of a partner component, through Livewire\'s update route', function () {
    Order::query()->create(['title' => 'First']);
    $this->actingAs(User::factory()->withPermissions(['orders.view'])->create(['email' => 'cy@partner.test']));

    $html = $this->get('/partners/orders')->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $encoded): string => html_entity_decode($encoded, ENT_QUOTES))
        ->first(fn (string $json): bool => json_decode($json, true)['memo']['name'] === 'hata::admin.resources.index');

    expect($snapshot)->toBeString();

    $update = fn () => $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['method' => 'sortBy', 'params' => ['title'], 'metadata' => []]]]],
    ]);

    $update()->assertOk();

    PartnerPanelProvider::$allows = false;

    $update()->assertForbidden();
});
