<?php

namespace Tests;

use App\Models\User;
use App\Providers\WorkbenchServiceProvider;
use Hata\Content\Types\PagesType;
use Hata\HataServiceProvider;
use Hata\Pages\Pages;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Foundation\Application;
use Illuminate\Testing\TestResponse;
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

    protected function setUp(): void
    {
        parent::setUp();

        // a developer's running `npm run dev` leaves a `hot` file in the package root: tests never read it
        $this->app->instance('hata.hot_file', sys_get_temp_dir().'/hata-test-hot-'.getmypid());
        $this->app->forgetScopedInstances();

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
    }

    /**
     * The suite tests the content mechanism, not the site's own list of types: whatever `config/hata.php` lists,
     * tests run with the pages type alone (and register a fixture type when they need another), so adding a type
     * to the site never changes a test's result and needs no test of its own.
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
            'hata.permissions.roles' => array_map(
                fn (array $permissions): array => array_values(array_filter($permissions, fn (string $permission): bool => ! $ownsPermission($permission))),
                (array) config('hata.permissions.roles'),
            ),
        ]);

        $this->app->forgetInstance(PermissionRegistry::class);
        $this->app->forgetInstance(ContentTypes::class);
        $this->app->forgetInstance(Resources::class);
        $this->app->forgetInstance(Pages::class);
        $this->app->make(ContentTypes::class);
        $this->app->make(Pages::class);
        $this->app->make(Resources::class);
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
