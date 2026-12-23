<?php

namespace Tests;

use App\Models\User;
use App\Providers\WorkbenchServiceProvider;
use Hata\Content\Types\HomeType;
use Hata\Content\Types\PagesType;
use Hata\HataServiceProvider;
use Hata\Pages\Pages;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Testing\TestResponse;
use Illuminate\View\DynamicComponent;
use Laravel\Fortify\Features;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Pages\CompanyPage;
use Tests\Fixtures\Pages\OwnViewFormPage;
use Tests\Fixtures\Pages\ReportsPage;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\OfficeResource;

abstract class TestCase extends BaseTestCase
{
    use WithWorkbench;

    /**
     * The host's other packages (Livewire, Flux, Fortify, spatie) are found by package discovery, as on a site.
     *
     * @var bool
     */
    protected $enablesPackageDiscoveries = true;

    /**
     * This process's own storage and public folders (Testbench's skeleton is shared by every `pest` process), so
     * suites on SQLite, MySQL and PostgreSQL may run at the same time: faked disks, compiled views, logs and
     * published files never meet another run's. Made on the first application, removed when the process ends.
     */
    private static ?string $processPath = null;

    /**
     * The application is pointed at this process's folders before its configuration loads, so every path the config
     * derives from `storage_path()` (disks, compiled views, logs) is the process's own.
     *
     * @return Application
     */
    protected function resolveApplication()
    {
        $app = parent::resolveApplication();

        $path = self::processPath();
        $app->useStoragePath("{$path}/storage");
        $app->usePublicPath("{$path}/public");

        return $app;
    }

    private static function processPath(): string
    {
        if (self::$processPath !== null) {
            return self::$processPath;
        }

        $path = sys_get_temp_dir().'/hata-tests-'.getmypid();
        $files = new Filesystem;
        $files->deleteDirectory($path);

        foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/testing', 'storage/framework/views', 'storage/logs', 'public'] as $folder) {
            $files->ensureDirectoryExists("{$path}/{$folder}");
        }

        $pid = getmypid();
        register_shutdown_function(static function () use ($files, $path, $pid): void {
            if (getmypid() === $pid) {
                $files->deleteDirectory($path);
            }
        });

        return self::$processPath = $path;
    }

    /**
     * Migrate once per process, not once per test: Testbench forgets the migrated in-memory SQLite database after
     * every test (and every class), so RefreshDatabase would run `migrate:fresh` before each one. Every test case of
     * the suite shares one schema, so the kept connection and its per-test transaction are enough, as on MySQL and
     * PostgreSQL. A test that loses its transaction still makes the next one migrate again (RefreshDatabase's own rule).
     */
    protected function setUpInteractsWithMigrations(): void
    {
        //
    }

    protected function tearDownInteractsWithMigrations(): void
    {
        foreach ($this->cachedTestMigratorProcessors as $migrator) {
            $migrator->rollback();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // a developer's running `npm run dev` leaves a `hot` file in the package root: tests never read it
        $this->app->instance('hata.hot_file', sys_get_temp_dir().'/hata-test-hot-'.getmypid());
        $this->app->forgetScopedInstances();

        // Laravel keeps the first application's compiler here, which knows none of a later test's component paths
        (fn () => [static::$compiler, static::$componentClasses] = [null, []])->bindTo(null, DynamicComponent::class)();

        $this->useKitContentTypes();

        // the site's own pages that replace the makers' list and edit page (MakerResource::pages()), as a site
        // registers its components
        Livewire::addComponent('fixtures.makers-index', viewPath: __DIR__.'/fixtures/views/livewire/makers-index.blade.php');
        Livewire::addComponent('fixtures.maker-edit', viewPath: __DIR__.'/fixtures/views/livewire/maker-edit.blade.php');
    }

    /**
     * Hata itself is listed too: Testbench discovers the root package only from a manifest its CLI wrote, and
     * Larastan rewrites that manifest without it.
     *
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HataServiceProvider::class, WorkbenchServiceProvider::class, ...self::$moduleProviders];
    }

    /**
     * A module's providers, listed after Hata's, for a test that builds a second application with them
     * (`createApplication()`): set it before, empty it after.
     *
     * @var list<class-string>
     */
    public static array $moduleProviders = [];

    /**
     * Config set before the providers boot, for a test that builds a second application with it
     * (`createApplication()`, `withBootConfig()`): set it before, empty it after.
     *
     * @var array<string, mixed>
     */
    public static array $bootConfig = [];

    /**
     * The workbench is the host application: its User model, its seeders for the maintenance page, its own
     * translations (the fixture resources' labels and permissions) and its resources.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app->useDatabasePath(dirname(__DIR__).'/workbench/database');
        $app->useLangPath(dirname(__DIR__).'/workbench/lang');

        $app['config']->set('auth.providers.users.model', User::class);

        // Laravel 13's skeleton hardens these and Testbench's does not: sessions hold JSON only and the cache
        // unserializes no objects, so code that would break on a real site breaks here too.
        $app['config']->set([
            'session.serialization' => 'json',
            'cache.serializable_classes' => false,
        ]);

        // the fixture themes (full, partial, broken, with-code, boot-fails and a folder that is not a key), never the host's themes/
        $app['config']->set('hata.themes.path', __DIR__.'/fixtures/themes');

        $app['config']->set('hata.resources', [MakerResource::class, MachineResource::class, OfficeResource::class]);
        $app['config']->set('hata.pages', [ReportsPage::class, CompanyPage::class, OwnViewFormPage::class]);
        $app['config']->set(self::$bootConfig);
    }

    /**
     * The suite tests the content mechanism, not the site's own list of types: whatever `config/hata.php` lists,
     * tests run with the pages type alone, without the home page's type (and register a fixture type, or call
     * useHomeType(), when they need another), so adding a type to the site never changes a test's result and needs
     * no test of its own.
     */
    private function useKitContentTypes(): void
    {
        $siteTypes = array_diff(array_keys($this->app->make(ContentTypes::class)->all()), ['pages']);

        if ($siteTypes === []) {
            return;
        }

        $ownsPermission = fn (string $permission): bool => in_array(explode('.', $permission)[0], $siteTypes, true);

        config([
            'hata.content.types' => [PagesType::class],
            'hata.content.home' => null,
            'hata.permissions.roles' => array_map(
                fn (array $permissions): array => array_values(array_filter($permissions, fn (string $permission): bool => ! $ownsPermission($permission))),
                (array) config('hata.permissions.roles'),
            ),
        ]);

        $this->rebuildContentRegistries();
    }

    /**
     * Switches the home page's type on (`hata.content.home`, HomeType or a subclass) after the suite's setUp() left it
     * off, with its permissions given to the editor role as the package's defaults give them. The admin's content
     * route already takes the key (it was registered with the package's config).
     *
     * @param  class-string<HomeType>  $class
     */
    public function useHomeType(string $class = HomeType::class): void
    {
        config([
            'hata.content.home' => $class,
            'hata.permissions.roles.editor' => [...(array) config('hata.permissions.roles.editor'), 'home.view', 'home.edit'],
        ]);

        $this->rebuildContentRegistries();
    }

    /**
     * Builds the permission, content type, resource, page and panel registries anew from the config.
     */
    private function rebuildContentRegistries(): void
    {
        $this->app->forgetInstance(PermissionRegistry::class);
        $this->app->forgetInstance(ContentTypes::class);
        $this->app->forgetInstance(Resources::class);
        $this->app->forgetInstance(Pages::class);
        // the panels registered their appearances into the registries just forgotten
        $this->app->forgetInstance(Panels::class);
        $this->app->make(ContentTypes::class);
        $this->app->make(Pages::class);
        $this->app->make(Resources::class);
        $this->app->make(Panels::class)->all();
    }

    /**
     * Every request of a test starts with fresh scoped services (PageMeta, HomePage) as a real request would.
     *
     * @param  string  $method
     * @param  string  $uri
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     * @param  string|null  $content
     * @return TestResponse<Response>
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
