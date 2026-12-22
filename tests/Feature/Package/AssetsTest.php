<?php

use App\Models\User;
use Hata\Hata;
use Hata\HataServiceProvider;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Assets\HataAssets;
use Hata\Support\Assets\HataVite;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

afterEach(function () {
    File::delete(app('hata.hot_file'));
    File::deleteDirectory(public_path('vendor/shop'));
});

it('renders hata tags from its own manifest without touching the host vite', function () {
    $html = (string) HataAssets::tags(['resources/css/app.css', 'resources/js/app.js']);

    expect($html)
        ->toContain('/vendor/hata/assets/app-')
        ->toContain('.css')
        ->toContain('.js')
        ->not->toContain('/build/');

    // the host's own Vite keeps its default build directory and hot file, and renders from the host's manifest
    File::ensureDirectoryExists(public_path('build'));
    File::put(public_path('build/manifest.json'), json_encode([
        'resources/js/host.js' => ['file' => 'assets/host-1.js', 'src' => 'resources/js/host.js', 'isEntry' => true],
    ]));

    try {
        $host = (string) app(Vite::class)(['resources/js/host.js']);
    } finally {
        File::deleteDirectory(public_path('build'));
    }

    expect($host)->toContain('/build/assets/host-1.js')
        ->and(app(Vite::class)->hotFile())->toBe(public_path('hot'));

    // one instance per request, so the manifest is parsed once
    expect(app(HataVite::class))->toBe(app(HataVite::class));
});

it('uses the hot file while the package dev server runs', function () {
    File::put(app('hata.hot_file'), 'http://localhost:5199');
    app()->forgetScopedInstances();

    expect((string) HataAssets::tags(['resources/css/app.css']))
        ->toContain('http://localhost:5199/@vite/client')
        ->toContain('http://localhost:5199/resources/css/app.css');
});

it('points static files at the published directory', function () {
    expect(HataAssets::url('favicon.ico'))->toEndWith('/vendor/hata/favicon.ico');
});

it('keeps the fonts and the favicons in the built directory', function () {
    expect(Hata::path('dist/favicon.ico'))->toBeFile()
        ->and(Hata::path('dist/favicon.svg'))->toBeFile()
        ->and(Hata::path('dist/apple-touch-icon.png'))->toBeFile()
        ->and(Hata::path('dist/fonts-manifest.json'))->toBeFile();
});

it('builds dynamic chunks that resolve under the published directory', function () {
    $manifest = json_decode(file_get_contents(Hata::path('dist/.vite/manifest.json')), true);
    $entries = collect($manifest)->filter(fn (array $chunk): bool => $chunk['isEntry'] ?? false)->keys()->all();

    expect($entries)->toEqualCanonicalizing([
        'resources/css/app.css', 'resources/css/site.css', 'resources/js/app.js', 'resources/js/passkeys.js',
        'resources/js/consent.js',
    ]);

    $app = file_get_contents(Hata::path('dist/'.$manifest['resources/js/app.js']['file']));

    expect($app)->toContain('/vendor/hata/')
        ->and(collect($manifest)->filter(fn (array $chunk): bool => $chunk['isDynamicEntry'] ?? false)->keys()->all())
        ->toContain('resources/js/rich-text.js', 'node_modules/cropperjs/dist/cropper.js');
});

it('appends module assets after hata\'s in the admin head', function (string $manifest) {
    File::ensureDirectoryExists(dirname(public_path('vendor/shop/'.$manifest)));
    File::put(public_path('vendor/shop/'.$manifest), json_encode([
        'resources/css/shop.css' => ['file' => 'assets/shop-abc123.css', 'src' => 'resources/css/shop.css', 'isEntry' => true],
    ]));

    app(AdminAssets::class)->add('vendor/shop', ['resources/css/shop.css']);
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();

    $hata = strpos($html, '/vendor/hata/assets/app-');
    $shop = strpos($html, '/vendor/shop/assets/shop-abc123.css');

    expect($hata)->not->toBeFalse()->and($shop)->not->toBeFalse()->and($shop)->toBeGreaterThan($hata);
})->with(['.vite/manifest.json', 'manifest.json']);

it('publishes dist under laravel-assets and hata-assets', function () {
    foreach (['laravel-assets', 'hata-assets'] as $tag) {
        $paths = HataServiceProvider::pathsToPublish(HataServiceProvider::class, $tag);

        expect($paths)->toHaveKey(Hata::path('dist'))
            ->and($paths[Hata::path('dist')])->toBe(public_path('vendor/hata'));
    }
});

it('leaves out an admin asset that is not built yet, never breaking the admin', function (?array $manifest) {
    File::deleteDirectory(public_path('vendor/unbuilt'));

    if ($manifest !== null) {
        File::ensureDirectoryExists(public_path('vendor/unbuilt/.vite'));
        File::put(public_path('vendor/unbuilt/.vite/manifest.json'), json_encode($manifest));
    }

    app(AdminAssets::class)->add('vendor/unbuilt', ['resources/css/built.css', 'resources/css/admin.css']);
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    config(['app.debug' => true]);

    Log::spy();
    $html = $this->get(route('admin.dashboard'))->assertOk()->getContent();
    $this->get(route('admin.dashboard'))->assertOk();

    // warned once, not on every admin request
    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_contains($message, '[resources/css/admin.css] of [vendor/unbuilt] is left out')))->once();
    expect($html)->toContain('resources/css/admin.css is not built in public/vendor/unbuilt')
        ->and(str_contains($html, '/vendor/unbuilt/assets/built-1.css'))->toBe($manifest !== null);
})->with([
    'no manifest' => [null],
    'a manifest without the entry' => [['resources/css/built.css' => ['file' => 'assets/built-1.css', 'src' => 'resources/css/built.css', 'isEntry' => true]]],
]);

it('leaves out an unbuilt admin asset even when the cache store is down', function () {
    File::deleteDirectory(public_path('vendor/unbuilt'));
    app(AdminAssets::class)->add('vendor/unbuilt', ['resources/css/admin.css']);
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache down'));
    Log::spy();
    config(['app.debug' => true]);

    $html = app(AdminAssets::class)->tags()->toHtml();

    // still warned (each time, the cache cannot say it was before) and still named in the page
    Log::shouldHaveReceived('warning')->with(Mockery::on(fn (string $message): bool => str_contains($message, '[resources/css/admin.css] of [vendor/unbuilt] is left out')))->once();
    expect($html)->toContain('resources/css/admin.css is not built in public/vendor/unbuilt')
        ->not->toContain('vendor/unbuilt/assets');
});

it('asks the cache about an unbuilt admin asset once per build state, however often the head is drawn', function (?array $manifest) {
    File::deleteDirectory(public_path('vendor/unbuilt'));

    if ($manifest !== null) {
        File::ensureDirectoryExists(public_path('vendor/unbuilt/.vite'));
        File::put(public_path('vendor/unbuilt/.vite/manifest.json'), json_encode($manifest));
    }

    app(AdminAssets::class)->add('vendor/unbuilt', ['resources/css/admin.css']);
    Cache::shouldReceive('add')->once()->andReturn(true);
    Log::spy();

    foreach (range(1, 3) as $ignored) {
        expect(app(AdminAssets::class)->tags()->toHtml())->not->toContain('vendor/unbuilt/assets');
    }

    Log::shouldHaveReceived('warning')->once();

    // a rebuild is a new state: the missing entry is asked about again
    if ($manifest !== null) {
        File::put(public_path('vendor/unbuilt/.vite/manifest.json'), json_encode($manifest));
        touch(public_path('vendor/unbuilt/.vite/manifest.json'), time() + 10);
        clearstatcache();
        Cache::shouldReceive('add')->once()->andReturn(false);
        app(AdminAssets::class)->tags();
    }
})->with([
    'no manifest' => [null],
    'a manifest without the entry' => [['resources/css/built.css' => ['file' => 'assets/built-1.css', 'src' => 'resources/css/built.css', 'isEntry' => true]]],
]);
