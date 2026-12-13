<?php

use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

it('serves the partner routes from a cached route list, building the panels once and registering no route', function () {
    // as `route:cache` writes the list, into a file of this test's own
    $routes = Route::getRoutes();
    $routes->refreshNameLookups();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    $path = storage_path('framework/routes-'.bin2hex(random_bytes(4)).'.php');
    File::put($path, '<?php app("router")->setCompiledRoutes('.var_export($routes->compile(), true).');');
    $_SERVER['APP_ROUTES_CACHE'] = $_ENV['APP_ROUTES_CACHE'] = $path;

    PartnerPanelProvider::$calls = 0;

    try {
        withBootConfig($this, [], function () {
            // what Laravel's route provider does with a cached route list (Testbench's application has none)
            require app()->getCachedRoutesPath();

            expect(app()->routesAreCached())->toBeTrue()
                // the panels were built once, for their definitions; nothing registered routes
                ->and(PartnerPanelProvider::$calls)->toBe(1)
                ->and(Route::getRoutes())->toBeInstanceOf(CompiledRouteCollection::class)
                ->and(Route::getRoutes()->getByName('partners.pages.stats')?->uri())->toBe('partners/stats');

            seedRolesAndPermissions();
            $this->actingAs(User::factory()->create(['email' => 'ann@partner.test']));

            $this->get('/partners/stats')->assertOk()->assertSee('Orders this month');
            $this->get('/partners')->assertOk();

            expect(route('partners.resources.index', ['resource' => 'orders']))->toEndWith('/partners/orders')
                ->and(PartnerPanelProvider::$calls)->toBe(1);
        });
    } finally {
        unset($_SERVER['APP_ROUTES_CACHE'], $_ENV['APP_ROUTES_CACHE']);
        File::delete($path);
    }
});
