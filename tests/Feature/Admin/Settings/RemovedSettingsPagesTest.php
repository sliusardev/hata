<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Setting;
use Hata\Pages\Pages;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

/**
 * A module that takes Hata's General and Media settings pages out of its admin.
 */
class RemovedSettingsPagesTestProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('site-settings')->remove('media-settings');
    }
}

test('links to a removed settings page are left out instead of failing', function () {
    seedRolesAndPermissions();
    $admin = User::factory()->withRole('admin')->create();
    $pdo = DB::connection()->getPdo();

    TestCase::$moduleProviders = [RemovedSettingsPagesTestProvider::class];

    try {
        // A second application, booted with the module's provider after Hata's, over this test's database.
        $app = $this->createApplication();
        $app['db']->connection()->setPdo($pdo);
        $app['router']->getRoutes()->refreshNameLookups();

        expect($app->make(Pages::class)->has('site-settings'))->toBeFalse()
            ->and($app['router']->has('admin.pages.site-settings'))->toBeFalse()
            ->and($app['router']->has('admin.pages.appearance-settings'))->toBeTrue();

        $hint = $app['view']->make('hata::partials.site.home-hint', ['hint' => 'choose'])->render();

        expect($hint)->toContain('data-test="home-hint"')->not->toContain('/admin/settings')
            ->and((new Setting(['key' => 'og_image']))->mediaUsageUrl('og_image', $admin))->toBeNull()
            ->and((new Setting(['key' => 'logo_light']))->mediaUsageUrl('logo_light', $admin))->toBe($app['url']->route('admin.pages.appearance-settings'));
    } finally {
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});
