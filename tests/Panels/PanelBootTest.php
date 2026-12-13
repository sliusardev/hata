<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Hata;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Support\Admin\AdminMenuItem;
use Tests\Fixtures\Panels\ResolvesPanelsEarlyProvider;

beforeEach(function () {
    seedRolesAndPermissions();
});

it('boots a panel once, the first time it is used: its widgets join its dashboard', function () {
    $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

    expect(PartnerPanelProvider::$boots)->toBe(0);

    $this->get('/partners')->assertOk()->assertSee('data-widget="partner-hello"', false);
    $this->get('/partners/stats')->assertOk();

    expect(PartnerPanelProvider::$boots)->toBe(1)
        ->and(Hata::panel('partners')->dashboard()->has('partner-hello'))->toBeTrue()
        ->and(Hata::dashboard()->has('partner-hello'))->toBeFalse();
});

it('boots no panel the request does not use', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    $this->get('/admin')->assertOk()->assertDontSee('data-widget="partner-hello"', false);

    expect(PartnerPanelProvider::$boots)->toBe(0);
});

it('gives the panel its menu items when Panels was resolved before Hata\'s providers booted', function () {
    withClusterModules($this, [ResolvesPanelsEarlyProvider::class], function () {
        $user = User::factory()->withRole('super-admin')->create();
        app(CurrentPanel::class)->set(Hata::panel('partners'));
        $keys = [];

        foreach (Hata::panel('partners')->menu()->for($user) as $group) {
            array_push($keys, ...array_map(fn (AdminMenuItem $item): string => $item->key, $group['items']));
        }

        expect($keys)->toContain('resources.orders', 'pages.stats');
    });
});

it('runs a booting() callback registered after a panel booted at once for that panel, and later for the others', function () {
    $panels = app(Panels::class);
    $panels->boot(Hata::panel('partners'));
    $seen = [];

    $panels->booting(function (Panel $panel) use (&$seen): void {
        $seen[] = $panel->getId();
    });

    expect($seen)->toBe(['partners']);

    $panels->boot(Hata::panel('admin'));
    $panels->boot(Hata::panel('partners'));

    expect($seen)->toBe(['partners', 'admin']);
});
