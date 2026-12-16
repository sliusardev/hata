<?php

use App\Hata\Clusters\FinanceCluster;
use App\Hata\Pages\LedgerPage;
use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Pages;
use Hata\Support\Pages\PageGenerator;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * `hata:cluster` writes into the site's app folder; `hata:page --cluster=` works, as MakePageTest, on a copy of the
 * host fixture with Hata's config published into it and the suite's own site language files.
 */
beforeEach(function () {
    $this->originalApp = $this->app->path();
    $this->root = sys_get_temp_dir().'/make-cluster-'.Str::random(12);

    File::copyDirectory(dirname(__DIR__, 2).'/fixtures/host', $this->root);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    File::copyDirectory(dirname(__DIR__, 3).'/workbench/lang', $this->root.'/lang');

    $this->app->useAppPath($this->root.'/app');
    $this->app->bind(PageGenerator::class, fn ($app): PageGenerator => new PageGenerator(
        $app->make(Pages::class),
        $app->make(PermissionRegistry::class),
        $this->root.'/app',
        $this->root.'/lang',
        $this->root.'/config/hata.php',
    ));
});

afterEach(function () {
    $this->app->useAppPath($this->originalApp);
    File::deleteDirectory($this->root);
});

it('writes a cluster and a page in it', function () {
    $this->artisan('hata:cluster', ['name' => 'Finance'])
        ->expectsOutputToContain('Cluster [finance] created at /admin/finance.')
        ->expectsOutputToContain('php artisan hata:page <Name> --cluster=Finance')
        ->assertSuccessful();

    $classFile = $this->root.'/app/Hata/Clusters/FinanceCluster.php';

    expect(File::get($classFile))->toContain('namespace App\Hata\Clusters;')
        ->toContain('use Hata\Pages\Cluster;')
        ->toContain('class FinanceCluster extends Cluster')
        ->toContain("return 'Finance';");

    require $classFile;

    $cluster = new FinanceCluster;

    expect($cluster)->toBeInstanceOf(Cluster::class)
        ->and($cluster->key())->toBe('finance')
        ->and($cluster->title())->toBe('Finance');

    $this->artisan('hata:page', ['name' => 'Ledger', '--cluster' => 'Finance'])
        ->expectsOutputToContain('Page [ledger] created at /admin/finance/ledger.')
        ->assertSuccessful();

    $page = File::get($this->root.'/app/Hata/Pages/LedgerPage.php');

    expect($page)->toContain('use App\Hata\Clusters\FinanceCluster;')
        ->toContain('public function cluster(): ?string')
        ->toContain('return FinanceCluster::class;');

    require $this->root.'/app/Hata/Pages/LedgerPage.php';

    expect((new LedgerPage)->cluster())->toBe(FinanceCluster::class);
});

it('takes the cluster as a class name too, and drops a trailing Cluster', function () {
    $this->artisan('hata:cluster', ['name' => 'StockCluster'])->assertSuccessful();

    expect(File::exists($this->root.'/app/Hata/Clusters/StockCluster.php'))->toBeTrue();

    require $this->root.'/app/Hata/Clusters/StockCluster.php';

    $this->artisan('hata:page', ['name' => 'Levels', '--cluster' => 'App\Hata\Clusters\StockCluster'])->assertSuccessful();

    expect(File::get($this->root.'/app/Hata/Pages/LevelsPage.php'))->toContain('use App\Hata\Clusters\StockCluster;')
        ->toContain('return StockCluster::class;');
});

it('refuses an unusable cluster and writes nothing', function (string $name, string $message) {
    $this->artisan('hata:cluster', ['name' => $name])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(File::exists($this->root.'/app/Hata/Clusters'))->toBeFalse();
})->with([
    'a name that is no class name' => ['123', 'cannot be a class name'],
    'a key a page has' => ['Reports', 'The key [reports] is already the page'],
    'a key of the admin\'s own section' => ['Users', 'The key [users] is the first segment of the admin\'s own pages'],
    'the key of Hata\'s All blocks' => ['Blocks', 'The key [blocks] is Hata\'s own: All blocks'],
    'the key of the pages\' route names' => ['Pages', 'The key [pages] names the routes of the admin\'s pages and clusters'],
    'the key of the clusters\' route names' => ['Clusters', 'The key [clusters] names the routes of the admin\'s pages and clusters'],
]);

it('refuses a cluster class file that exists, and a page --cluster that is no class name', function () {
    File::ensureDirectoryExists($this->root.'/app/Hata/Clusters');
    File::put($this->root.'/app/Hata/Clusters/SalesCluster.php', '<?php // mine');

    $this->artisan('hata:cluster', ['name' => 'Sales'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(File::get($this->root.'/app/Hata/Clusters/SalesCluster.php'))->toBe('<?php // mine');

    $this->artisan('hata:page', ['name' => 'Ledger', '--cluster' => '12 bad'])
        ->expectsOutputToContain('The cluster [12 bad] cannot be a class name')
        ->assertFailed();

    expect(File::exists($this->root.'/app/Hata/Pages/LedgerPage.php'))->toBeFalse();
});

it('refuses a page --cluster whose class does not exist or is not a Cluster, and writes nothing', function (string $cluster, string $message) {
    $this->artisan('hata:page', ['name' => 'Ledger', '--cluster' => $cluster])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(File::exists($this->root.'/app/Hata/Pages/LedgerPage.php'))->toBeFalse()
        ->and(File::get($this->root.'/config/hata.php'))->not->toContain('LedgerPage');
})->with([
    'a missing class' => ['Missing', 'The cluster [Missing] has no class [App\Hata\Clusters\MissingCluster]. Write it first: php artisan hata:cluster Missing.'],
    'a class that is no cluster' => ['Hata\Pages\Page', 'The cluster [Hata\Pages\Page] is the class [Hata\Pages\Page], which is not a subclass of Hata\Pages\Cluster.'],
]);
