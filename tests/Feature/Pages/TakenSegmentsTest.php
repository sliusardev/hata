<?php

use Hata\Pages\Pages;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Route;

it('reads a cached route list once, however often it is asked', function () {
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
        $first = Pages::takenSegments();

        foreach (range(1, 19) as $ignored) {
            expect(Pages::takenSegments())->toBe($first);
        }

        expect($routes->reads)->toBe(1)
            ->and($first)->toContain('content', 'media', 'users');

        // another admin path is read again
        config(['hata.panel.path' => 'office']);

        expect(Pages::takenSegments())->toBe(Pages::RESERVED)
            ->and($routes->reads)->toBe(2);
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
