<?php

use Hata\Features\Feature;
use Hata\Features\Features;
use Hata\Hata;
use Hata\Http\Middleware\EnsureFeatureIsActive;
use Hata\Models\Setting;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    Features::forgetWarnings();
    Hata::features()
        ->add(Feature::make('cart'))
        ->add(Feature::make('sale')->default(false));
});

/**
 * @return array<string, bool>|null
 */
function storedFeatures(): ?array
{
    return app(SiteSettings::class)->value('features');
}

it('is at its default until somebody switches it', function () {
    expect(Hata::features()->active('cart'))->toBeTrue()
        ->and(Hata::features()->inactive('cart'))->toBeFalse()
        ->and(Hata::features()->active('sale'))->toBeFalse()
        ->and(Hata::features()->inactive('sale'))->toBeTrue();
});

it('follows a switch at once and stores only what differs from the default', function () {
    Hata::features()->switch(['cart' => false, 'sale' => true]);

    expect(Hata::features()->active('cart'))->toBeFalse()
        ->and(Hata::features()->active('sale'))->toBeTrue()
        ->and(storedFeatures())->toBe(['cart' => false, 'sale' => true]);

    Hata::features()->switch(['cart' => true]);

    expect(Hata::features()->active('cart'))->toBeTrue()
        ->and(storedFeatures())->toBe(['sale' => true]);

    Hata::features()->switch(['sale' => false]);

    expect(Setting::query()->where('key', 'features')->exists())->toBeFalse();
});

it('keeps a choice when the code changes the default', function () {
    Hata::features()->switch(['cart' => false]);
    Hata::features()->modify('cart', fn (Feature $feature): Feature => $feature->default(false));
    expect(Hata::features()->active('cart'))->toBeFalse();

    Hata::features()->modify('cart', fn (Feature $feature): Feature => $feature->default(true));
    expect(Hata::features()->active('cart'))->toBeFalse();
});

it('keeps the choice of a feature whose package is gone', function () {
    app(SiteSettings::class)->put(['features' => ['gone' => false]]);

    Hata::features()->switch(['cart' => false]);
    expect(storedFeatures())->toBe(['gone' => false, 'cart' => false]);

    Hata::features()->add(Feature::make('gone'));
    expect(Hata::features()->active('gone'))->toBeFalse();
});

it('keeps a switch another request made since the settings were read', function () {
    expect(app(SiteSettings::class)->stored())->not->toHaveKey('features');

    // written behind this request's copy of the settings and the cache
    Setting::query()->create(['key' => 'features', 'value' => json_encode(['cart' => false])]);
    Hata::features()->switch(['sale' => true]);

    expect(storedFeatures())->toBe(['cart' => false, 'sale' => true])
        ->and(Hata::features()->active('cart'))->toBeFalse();
});

it('leaves the choices it is not asked about, though a default now equals one', function () {
    Hata::features()->switch(['cart' => false]);
    Hata::features()->modify('cart', fn (Feature $feature): Feature => $feature->default(false));
    Hata::features()->switch(['sale' => true]);

    expect(storedFeatures())->toBe(['cart' => false, 'sale' => true]);
});

it('switches a feature whose key is a number', function () {
    Hata::features()->add(Feature::make('2026'))->switch(['2026' => false, 'cart' => false]);

    expect(Hata::features()->active('2026'))->toBeFalse()
        ->and(Hata::features()->active('cart'))->toBeFalse();
});

it('refuses to switch a feature nobody declared', function () {
    Hata::features()->switch(['nothing' => false]);
})->throws(InvalidArgumentException::class, '[nothing]');

it('runs one of two closures', function () {
    expect(Hata::features()->when('cart', fn (): string => 'on', fn (): string => 'off'))->toBe('on')
        ->and(Hata::features()->when('sale', fn (): string => 'on', fn (): string => 'off'))->toBe('off')
        ->and(Hata::features()->when('sale', fn (): string => 'on'))->toBeNull();
});

it('leaves a removed feature at its default, whatever was stored, and without a switch', function () {
    Hata::features()->switch(['cart' => false]);
    Hata::features()->remove('cart');

    expect(Hata::features()->active('cart'))->toBeTrue()
        ->and(Hata::features()->has('cart'))->toBeFalse()
        ->and(array_column(Hata::features()->all(), 'key'))->not->toContain('cart')
        ->and(fn () => Hata::features()->switch(['cart' => true]))->toThrow(InvalidArgumentException::class);

    Hata::features()->modify('cart', fn (Feature $feature): Feature => $feature->default(false));
    expect(Hata::features()->active('cart'))->toBeFalse();
});

it('reports a removal that matches nothing', function () {
    Hata::features()->remove('nothing');

    expect(Hata::features()->inspect()['unmatched'])->toBe(['remove [nothing]']);
});

it('throws for an unknown key where a developer sees it', function () {
    Hata::features()->active('crat');
})->throws(LogicException::class, 'The feature [crat] is not declared');

it('is off for an unknown key elsewhere, with one warning', function () {
    app()->detectEnvironment(fn (): string => 'production');
    Log::spy();

    expect(Hata::features()->active('crat'))->toBeFalse()
        ->and(Hata::features()->active('crat'))->toBeFalse();

    Log::shouldHaveReceived('warning')->once();
});

it('refuses a check while the application starts', function () {
    $booted = new ReflectionProperty(app(), 'booted');
    $booted->setValue(app(), false);

    try {
        expect(fn () => Hata::features()->active('cart'))->toThrow(LogicException::class, 'while the application starts');
    } finally {
        $booted->setValue(app(), true);
    }
});

it('groups the features by category, in order, without the empty ones', function () {
    Hata::features()
        ->category('shop', 'Shop', order: 5)
        ->category('empty', 'Empty', order: 1)
        ->add(Feature::make('wishlist')->category('shop')->order(20))
        ->add(Feature::make('compare')->category('shop')->order(10));

    $categories = Hata::features()->categories();

    expect(array_keys($categories))->toBe(['shop', 'site'])
        ->and($categories['shop']['label'])->toBe('Shop')
        ->and(array_column($categories['shop']['features'], 'key'))->toBe(['compare', 'wishlist'])
        ->and(array_column($categories['site']['features'], 'key'))->toContain('cart', 'sale');
});

it('refuses a feature of a category nobody declared', function () {
    Hata::features()->add(Feature::make('wishlist')->category('shop'));

    Hata::features()->all();
})->throws(LogicException::class, 'its category [shop] was never declared');

it('names a feature after its key until it has a label', function () {
    expect(Feature::make('quick-order')->label)->toBe('Quick Order')
        ->and(Feature::make('quick-order')->label('Buy now')->label)->toBe('Buy now')
        ->and(Feature::make('quick-order')->description('No button')->description)->toBe('No button');
});

it('shows the part of a view the feature is on for', function () {
    $view = "@hataFeature('cart')cart @else phone @endhataFeature";

    expect(trim(Blade::render($view)))->toBe('cart')
        ->and(hata_feature('cart'))->toBeTrue();

    Hata::features()->switch(['cart' => false]);

    expect(trim(Blade::render($view)))->toBe('phone')
        ->and(hata_feature('cart'))->toBeFalse();
});

it('answers 404 on a route of a feature that is off', function () {
    Route::get('cart-page', fn (): string => 'cart')->middleware('hata.feature:cart');
    Route::get('cart-sale-page', fn (): string => 'both')->middleware('hata.feature:cart,sale');

    $this->get('cart-page')->assertOk();
    $this->get('cart-sale-page')->assertNotFound();

    Hata::features()->switch(['cart' => false, 'sale' => true]);

    $this->get('cart-page')->assertNotFound();
    $this->get('cart-sale-page')->assertNotFound();
});

it('keeps the middleware on the update requests of a Livewire component', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(EnsureFeatureIsActive::class);
});

it('works with cached routes', function () {
    Route::get('cart-page', fn (): string => 'cart')->middleware('hata.feature:cart')->name('cart-page');
    $routes = Route::getRoutes();
    $routes->refreshNameLookups();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    app('router')->setCompiledRoutes($routes->compile());

    $this->get('cart-page')->assertOk();
    Hata::features()->switch(['cart' => false]);
    $this->get('cart-page')->assertNotFound();
});

it('reads a switch made elsewhere before the next job of a worker', function () {
    expect(Hata::features()->active('cart'))->toBeTrue();

    // another process writes the row and clears the shared cache
    Setting::query()->create(['key' => 'features', 'value' => json_encode(['cart' => false])]);
    Cache::forget(SiteSettings::CACHE_KEY);
    event(new JobProcessing('database', new SyncJob(app(), '{}', 'database', 'default')));

    expect(Hata::features()->active('cart'))->toBeFalse();
});

it('asks the database nothing', function () {
    DB::enableQueryLog();

    foreach (range(1, 20) as $time) {
        Hata::features()->active('cart');
    }

    expect(DB::getQueryLog())->toBe([]);
});

it('moves the sitemap, whose pages a feature may hide', function () {
    Hata::features()->switch(['cart' => false]);

    expect(Setting::query()->where('key', Sitemap::CHANGED_SETTING)->exists())->toBeTrue();
});

it('keeps the switches out of the config cache', function () {
    Hata::features()->switch(['cart' => false]);
    config(['hata.features' => []]);

    SiteSettings::withoutApplying(fn () => app(SiteSettings::class)->apply());

    expect(config('hata.features'))->toBe([]);
});
