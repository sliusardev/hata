<?php

use Hata\Pages\Pages;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Route;

it('does not read a cached route list: the build that cached it already refused every clash', function () {
    $original = Route::getRoutes();
    $compiled = $original->compile();

    $routes = new class($compiled['compiled'], $compiled['attributes']) extends CompiledRouteCollection
    {
        public int $reads = 0;

        public function getRoutes()
        {
            $this->reads++;

            return parent::getRoutes();
        }
    };
    $routes->setRouter(app('router'))->setContainer(app());

    // as `route:cache` leaves it (Router::setCompiledRoutes() makes its own collection, so it is put in place directly)
    $swap = fn (object $collection) => (new ReflectionProperty(app('router'), 'routes'))->setValue(app('router'), $collection);
    $swap($routes);

    try {
        foreach (range(1, 20) as $ignored) {
            expect(Pages::takenSegments())->toBe(Pages::RESERVED);
        }

        expect($routes->reads)->toBe(0);
    } finally {
        $swap($original);
    }
});

it('reads a route list being built again once a route is added or the admin path changes', function () {
    $first = Pages::takenSegments();

    expect(Pages::takenSegments())->toBe($first)
        ->and($first)->not->toContain('workshop');

    Route::get('admin/workshop', fn () => 'ok')->name('admin.workshop');
    Route::getRoutes()->refreshNameLookups();

    expect(Pages::takenSegments())->toContain('workshop');

    config(['hata.panel.path' => 'office']);

    expect(Pages::takenSegments())->not->toContain('workshop');
});
