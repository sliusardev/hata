<?php

use App\Models\User;
use Hata\Pages\Dashboard;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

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
