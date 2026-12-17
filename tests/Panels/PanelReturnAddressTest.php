<?php

use App\Models\User;
use Hata\Hata;
use Hata\Resources\RelationManagers\ReturnAddress;
use Hata\Resources\Resources;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

it('accepts a parent\'s edit page only in the panel the child\'s page is in', function () {
    $bosch = new Maker;
    $bosch->forceFill(['name' => 'Bosch'])->save();
    $machines = app(Resources::class)->get('machines');
    $return = "/admin/resources/makers/{$bosch->id}/edit?relation=machines";

    // the machines are in both panels; the makers, whose manager lists them, only in the admin
    expect(ReturnAddress::parse($return, Hata::panel('admin'), $machines))->not->toBeNull()
        ->and(ReturnAddress::parse($return, Hata::panel('partners'), $machines))->toBeNull()
        ->and(ReturnAddress::parse("/partners/makers/{$bosch->id}/edit?relation=machines", Hata::panel('partners'), $machines))->toBeNull();
});

it('reads the parent\'s edit page from a cached route list', function () {
    $bosch = new Maker;
    $bosch->forceFill(['name' => 'Bosch'])->save();
    $routes = Route::getRoutes();
    $routes->refreshNameLookups();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    $path = storage_path('framework/routes-'.bin2hex(random_bytes(4)).'.php');
    File::put($path, '<?php app("router")->setCompiledRoutes('.var_export($routes->compile(), true).');');
    $_SERVER['APP_ROUTES_CACHE'] = $_ENV['APP_ROUTES_CACHE'] = $path;
    $user = auth()->user();

    try {
        withBootConfig($this, [], function () use ($bosch, $user) {
            require app()->getCachedRoutesPath();
            $this->actingAs($user);

            $machines = app(Resources::class)->get('machines');
            $address = ReturnAddress::parse("/admin/resources/makers/{$bosch->id}/edit?relation=machines", Hata::panel('admin'), $machines);

            expect(Route::getRoutes())->toBeInstanceOf(CompiledRouteCollection::class)
                ->and($address?->owner->is($bosch))->toBeTrue()
                ->and(ReturnAddress::parse("/admin/resources/makers/{$bosch->id}/edit/more?relation=machines", Hata::panel('admin'), $machines))->toBeNull()
                ->and(ReturnAddress::parse('/admin/resources/makers/abc/edit?relation=machines', Hata::panel('admin'), $machines))->toBeNull();
        });
    } finally {
        unset($_SERVER['APP_ROUTES_CACHE'], $_ENV['APP_ROUTES_CACHE']);
        File::delete($path);
    }
});
