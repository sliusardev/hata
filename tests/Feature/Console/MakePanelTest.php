<?php

use App\Hata\Panels\PartnersPanelProvider;
use Hata\Hata;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;
use Hata\Panels\PanelProvider;
use Hata\Support\Install\HostPaths;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * `hata:panel` writes into a copy of a site: its own app folder and Hata's config published into it.
 */
beforeEach(function () {
    $this->originalApp = $this->app->path();
    $this->originalConfig = $this->app->configPath();
    $this->root = storage_path('make-panel-'.Str::random(12));

    File::ensureDirectoryExists($this->root.'/app');
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    File::copy(dirname(__DIR__, 2).'/fixtures/host/vite.config.js', $this->root.'/vite.config.js');

    $this->app->useAppPath($this->root.'/app');
    $this->app->useConfigPath($this->root.'/config');
    $this->app->instance(HostPaths::class, HostPaths::under($this->root));
});

afterEach(function () {
    $this->app->useAppPath($this->originalApp);
    $this->app->useConfigPath($this->originalConfig);
    File::deleteDirectory($this->root);
});

it('writes the provider and lists it in the config after the admin', function () {
    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain('Panel [partners] created at /partners.')
        ->assertSuccessful();

    $classFile = $this->root.'/app/Hata/Panels/PartnersPanelProvider.php';

    expect(File::get($classFile))->toContain('namespace App\Hata\Panels;')
        ->toContain('class PartnersPanelProvider extends PanelProvider')
        ->toContain("->id('partners')")
        ->toContain("->path('partners')")
        ->toContain('->resources([])')
        ->toContain('->pages([])')
        ->toContain("->viteTheme('resources/css/panels/partners.css')")
        ->toContain('return true;');

    require $classFile;

    $provider = new PartnersPanelProvider;
    $panel = $provider->panel(new Panel($provider));

    expect($provider)->toBeInstanceOf(PanelProvider::class)
        ->and($panel->getId())->toBe('partners')
        ->and($panel->getPath())->toBe('partners')
        ->and($panel->getViteTheme())->toBe(['entries' => ['resources/css/panels/partners.css'], 'buildDirectory' => 'build']);

    $config = require $this->root.'/config/hata.php';

    expect($config['panels'])->toBe([AdminPanelProvider::class, 'App\Hata\Panels\PartnersPanelProvider'])
        ->and(File::get($this->root.'/config/hata.php'))->toContain('use App\Hata\Panels\PartnersPanelProvider;');
});

it('takes a name with the suffix and in two words', function () {
    $this->artisan('hata:panel', ['name' => 'ClientPortalPanel'])
        ->expectsOutputToContain('Panel [client-portal] created at /client-portal.')
        ->assertSuccessful();

    expect(File::get($this->root.'/app/Hata/Panels/ClientPortalPanelProvider.php'))->toContain("->id('client-portal')");
});

it('refuses a panel that exists', function () {
    $this->artisan('hata:panel', ['name' => 'Partners'])->assertSuccessful();
    $config = File::get($this->root.'/config/hata.php');

    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(File::get($this->root.'/config/hata.php'))->toBe($config);
});

it('refuses a reserved id, the admin and a name that is no class name', function (string $name, string $message) {
    $config = File::get($this->root.'/config/hata.php');

    $this->artisan('hata:panel', ['name' => $name])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(File::get($this->root.'/config/hata.php'))->toBe($config)
        ->and(File::isDirectory($this->root.'/app/Hata/Panels'))->toBeFalse();
})->with([
    'reserved' => ['Account', 'The id [account] is reserved'],
    'the names of the payment addresses' => ['Payments', 'The id [payments] is reserved'],
    'admin' => ['Admin', 'The id [admin] is the admin'],
    'not a class name' => ['9 lives', 'cannot be a class name'],
    'a Laravel segment' => ['Api', 'cannot use the path [api]'],
    'a Fortify segment' => ['User', 'cannot use the path [user]'],
    'the health check' => ['Up', 'cannot use the path [up]'],
    'a language code' => ['Uk', 'cannot use the path [uk]: it is a content language code'],
]);

it('refuses a path that is the first segment of a site route', function () {
    Route::get('export/orders', fn () => 'ok');
    $config = File::get($this->root.'/config/hata.php');

    $this->artisan('hata:panel', ['name' => 'Export'])
        ->expectsOutputToContain('another route already uses it as its first segment')
        ->assertFailed();

    expect(File::get($this->root.'/config/hata.php'))->toBe($config)
        ->and(File::isDirectory($this->root.'/app/Hata/Panels'))->toBeFalse();
});

it('adds the whole panels section, the admin first, to a config published before panels existed', function () {
    $file = $this->root.'/config/hata.php';
    $source = File::get($file);
    $start = strpos($source, "    /*\n    |--------------------------------------------------------------------------\n    | Panels");
    $end = strpos($source, "    ],\n", strpos($source, "'panels' => [")) + strlen("    ],\n\n");
    File::put($file, substr($source, 0, $start).substr($source, $end));

    expect(array_key_exists('panels', require $file))->toBeFalse();

    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain('Panel [partners] created at /partners.')
        ->assertSuccessful();

    $config = require $file;

    expect($config['panels'])->toBe([AdminPanelProvider::class, 'App\Hata\Panels\PartnersPanelProvider'])
        ->and(File::get($file))->toContain("    | Panels\n")
        ->toContain('use App\Hata\Panels\PartnersPanelProvider;');
});

it('prints the lines with the admin and fails when the config cannot be edited', function () {
    $file = $this->root.'/config/hata.php';
    File::put($file, "<?php\n\nreturn ['panels' => [\\Hata\\Panels\\AdminPanelProvider::class]];\n");

    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain('The panel is not registered until')
        ->expectsOutputToContain('AdminPanelProvider::class,')
        ->expectsOutputToContain('PartnersPanelProvider::class,')
        ->assertFailed();

    expect(File::get($file))->toBe("<?php\n\nreturn ['panels' => [\\Hata\\Panels\\AdminPanelProvider::class]];\n");
});

it('writes the panel\'s CSS and its Vite input, and reminds to build', function () {
    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain('resources/css/panels/partners.css')
        ->expectsOutputToContain('npm run build')
        ->assertSuccessful();

    expect(File::get($this->root.'/resources/css/panels/partners.css'))->toBe(File::get(Hata::path('stubs/panel-css.stub')))
        ->and(File::get($this->root.'/vite.config.js'))->toContain("input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/panels/partners.css'],");
});

it('never overwrites the site\'s own panel CSS', function () {
    File::ensureDirectoryExists($this->root.'/resources/css/panels');
    File::put($this->root.'/resources/css/panels/partners.css', '/* mine */');

    $this->artisan('hata:panel', ['name' => 'Partners'])->assertSuccessful();

    expect(File::get($this->root.'/resources/css/panels/partners.css'))->toBe('/* mine */')
        ->and(File::get($this->root.'/vite.config.js'))->toContain("'resources/css/panels/partners.css'");
});

it('prints the Vite line to add by hand when it cannot read the config, and still creates the panel', function () {
    File::put($this->root.'/vite.config.js', "export default { plugins: [laravel({ input: entries })] };\n");

    $this->artisan('hata:panel', ['name' => 'Partners'])
        ->expectsOutputToContain("'resources/css/panels/partners.css',")
        ->assertSuccessful();

    expect(File::get($this->root.'/vite.config.js'))->toBe("export default { plugins: [laravel({ input: entries })] };\n")
        ->and($this->root.'/resources/css/panels/partners.css')->toBeFile();
});
