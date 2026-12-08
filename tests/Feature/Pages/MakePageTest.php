<?php

use App\Hata\Pages\SalesSummaryPage;
use App\Models\User;
use Hata\Hata;
use Hata\Pages\Pages;
use Hata\Support\Pages\PageGenerator;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * The generator works on a copy of the host fixture (tests/fixtures/host) with Hata's config published into it and
 * the suite's own site language files (workbench/lang, which already hold the fixture page's lines).
 */
beforeEach(function () {
    $this->root = sys_get_temp_dir().'/make-page-'.Str::random(12);

    File::copyDirectory(dirname(__DIR__, 2).'/fixtures/host', $this->root);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    File::copyDirectory(dirname(__DIR__, 3).'/workbench/lang', $this->root.'/lang');

    $this->app->bind(PageGenerator::class, fn ($app): PageGenerator => new PageGenerator(
        $app->make(Pages::class),
        $app->make(PermissionRegistry::class),
        $this->root.'/app',
        $this->root.'/lang',
        $this->root.'/config/hata.php',
    ));
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

/** @return array<string, string> */
function makePageFiles(string $root): array
{
    $files = [];

    foreach (File::allFiles($root) as $file) {
        $files[$file->getRelativePathname()] = $file->getContents();
    }

    ksort($files);

    return $files;
}

test('it writes the page class, its config entry and its lines in every language', function () {
    seedRolesAndPermissions();

    $this->artisan('hata:page', ['name' => 'SalesSummary'])
        ->expectsOutputToContain('Page [sales-summary] created at /admin/sales-summary.')
        ->assertSuccessful();

    $classFile = $this->root.'/app/Hata/Pages/SalesSummaryPage.php';

    expect(File::get($classFile))->toContain('namespace App\Hata\Pages;')
        ->toContain('class SalesSummaryPage extends Page')
        ->toContain('use App\Models\User;')
        ->toContain('public static string $model = User::class;')
        ->and(File::exists($this->root.'/resources/views'))->toBeFalse();

    if (! class_exists(SalesSummaryPage::class, false)) {
        require $classFile;
    }

    $page = new SalesSummaryPage;

    expect($page->key())->toBe('sales-summary')
        ->and($page->permission())->toBe('sales-summary.view')
        ->and((require $this->root.'/config/hata.php')['pages'])->toBe([SalesSummaryPage::class])
        ->and(File::get($this->root.'/config/hata.php'))->toContain("use App\Hata\Pages\SalesSummaryPage;\n")
        ->toContain("    'pages' => [\n        SalesSummaryPage::class,\n    ],\n");

    foreach (['en', 'uk'] as $locale) {
        $pages = require "{$this->root}/lang/{$locale}/hata_pages.php";
        $permissions = require "{$this->root}/lang/{$locale}/hata_permissions.php";
        $workbench = dirname(__DIR__, 3)."/workbench/lang/{$locale}";

        expect($pages['sales-summary'])->toBe(['label' => 'Sales summary', 'fields' => ['name' => 'Name', 'email' => 'Email', 'created_at' => 'Created']])
            ->and($pages['reports'])->toBe((require "{$workbench}/hata_pages.php")['reports'])
            ->and($permissions['groups']['sales-summary'])->toBe('Sales summary')
            ->and($permissions['items']['sales-summary'])->toBe(['view' => 'View sales summary'])
            ->and($permissions['items']['makers'])->toBe((require "{$workbench}/hata_permissions.php")['items']['makers']);
    }

    Hata::pages()->add(SalesSummaryPage::class);
    app('translator')->getLoader()->addPath($this->root.'/lang');
    app('translator')->setLoaded([]);

    expect(Hata::pages()->find('sales-summary')?->class)->toBe(SalesSummaryPage::class)
        ->and($page->label())->toBe('Sales summary')
        ->and(app(PermissionRegistry::class)->permissionLabel('sales-summary.view'))->toBe('View sales summary');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'sales-summary.view'])->create(['name' => 'Olena Writer']));

    Livewire::test(SalesSummaryPage::class)
        ->assertSeeHtml('data-test="page-header"')
        ->assertSeeHtml('data-test="list-table"')
        ->assertSee('Sales summary')
        ->assertSee('Olena Writer')
        ->assertSee('Email');
});

test('it refuses an unusable page and changes nothing', function (string $name, string $message, ?Closure $prepare = null) {
    $prepare?->call($this);
    $before = makePageFiles($this->root);

    $this->artisan('hata:page', ['name' => $name])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(makePageFiles($this->root))->toBe($before);
})->with([
    'a name that is no class name' => ['123', 'cannot be a class name'],
    'a key another page has' => ['Reports', 'The page [reports] is already registered.'],
    'a key of the admin\'s own section' => ['Users', 'The key [users] is the first segment of the admin\'s own pages'],
    'a key that is a permission group' => ['Makers', 'The key [makers] is already a permission group'],
    'an existing class file' => ['Sales', 'already exists', function () {
        File::ensureDirectoryExists($this->root.'/app/Hata/Pages');
        File::put($this->root.'/app/Hata/Pages/SalesPage.php', '<?php // mine');
    }],
]);

test('a trailing Page is dropped from the name', function () {
    $this->artisan('hata:page', ['name' => 'StockPage'])->assertSuccessful();

    expect(File::exists($this->root.'/app/Hata/Pages/StockPage.php'))->toBeTrue();
});

test('it refuses to run while the config is cached', function () {
    $this->app->instance('config_loaded_from_cache', true);
    $before = makePageFiles($this->root);

    $this->artisan('hata:page', ['name' => 'SalesSummary'])
        ->expectsOutputToContain('The config is cached')
        ->assertFailed();

    expect(makePageFiles($this->root))->toBe($before);
});

test('a second run for the same name is refused and changes nothing', function () {
    $this->artisan('hata:page', ['name' => 'Sales'])->assertSuccessful();
    $before = makePageFiles($this->root);

    $this->artisan('hata:page', ['name' => 'Sales'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(makePageFiles($this->root))->toBe($before);
});

test('a failure at the language files puts the config back and removes what it wrote', function () {
    $before = makePageFiles($this->root);
    chmod($this->root.'/lang/uk/hata_permissions.php', 0444);

    $this->artisan('hata:page', ['name' => 'Sales'])
        ->expectsOutputToContain('Nothing was changed')
        ->assertFailed();

    chmod($this->root.'/lang/uk/hata_permissions.php', 0644);

    expect(makePageFiles($this->root))->toBe($before)
        ->and(File::exists($this->root.'/app/Hata/Pages/SalesPage.php'))->toBeFalse();
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root may write a read-only file');

test('it publishes the hata config and writes the language files when the site has none', function () {
    File::delete($this->root.'/config/hata.php');
    File::deleteDirectory($this->root.'/lang');

    $this->artisan('hata:page', ['name' => 'Sales'])->assertSuccessful();

    $config = require $this->root.'/config/hata.php';

    expect($config['pages'])->toBe(['App\Hata\Pages\SalesPage'])
        ->and($config['admin']['path'])->toBe('admin')
        ->and((require $this->root.'/lang/en/hata_pages.php')['sales']['label'])->toBe('Sales')
        ->and((require $this->root.'/lang/uk/hata_permissions.php')['items']['sales'])->toBe(['view' => 'View sales']);
});

test('a file it created is listed once, as created or published, never as updated too', function () {
    $this->withoutMockingConsoleOutput();
    File::delete($this->root.'/config/hata.php');
    File::deleteDirectory($this->root.'/lang');

    expect(Artisan::call('hata:page', ['name' => 'Sales']))->toBe(0);

    $output = Artisan::output();

    expect($output)->toContain('published')
        ->and(preg_match_all('#/hata_pages\\.php[ .]+created#', $output))->toBe(2)
        ->and($output)->not->toContain('updated');
});

test('it leaves a file of another shape alone and prints its lines to add by hand', function () {
    File::put($this->root.'/lang/en/hata_permissions.php', "<?php\n\nreturn array_merge([], []);\n");

    $this->artisan('hata:page', ['name' => 'Sales'])
        ->expectsOutputToContain('Add these lines by hand')
        ->expectsOutputToContain("'sales' => 'Sales',")
        ->assertSuccessful();

    expect(File::get($this->root.'/lang/en/hata_permissions.php'))->toBe("<?php\n\nreturn array_merge([], []);\n");
});

test('its last line names hata:permissions-sync', function () {
    $this->withoutMockingConsoleOutput();

    expect(Artisan::call('hata:page', ['name' => 'Sales']))->toBe(0);

    $lines = array_values(array_filter(array_map(trim(...), explode("\n", Artisan::output()))));

    expect(end($lines))->toContain('php artisan hata:permissions-sync');
});
