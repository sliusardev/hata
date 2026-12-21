<?php

use App\Models\User;
use Hata\Hata;
use Hata\Livewire\Admin\Settings\MediaSettingsPage;
use Hata\Models\Media;
use Hata\Pages\Pages;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A module that takes Hata's media library and its optimize and move pages out of its admin.
 */
class RemovedMediaPagesTestProvider extends ServiceProvider
{
    public function boot(): void
    {
        Hata::pages()->remove('media')->remove('media-optimize')->remove('media-move');
    }
}

test('links to the removed media pages are left out or fall back instead of failing', function () {
    seedRolesAndPermissions();
    $admin = User::factory()->withRole('admin')->create();
    $media = Media::factory()->create();
    $pdo = DB::connection()->getPdo();

    TestCase::$moduleProviders = [RemovedMediaPagesTestProvider::class];

    try {
        // A second application, booted with the module's provider after Hata's, over this test's database.
        $app = $this->createApplication();
        $app['db']->connection()->setPdo($pdo);
        $app['router']->getRoutes()->refreshNameLookups();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        Container::setInstance($app);
        $app['auth']->guard()->setUser($admin);
        Storage::fake('local');
        Storage::disk('local')->put($media->path, 'image');

        expect($app->make(Pages::class)->has('media'))->toBeFalse()
            ->and($app['router']->has('admin.pages.media'))->toBeFalse()
            ->and($app['router']->has('admin.pages.media-optimize'))->toBeFalse()
            ->and($app['router']->has('admin.media.crop'))->toBeTrue();

        Livewire::test('hata::admin.media.crop', ['media' => $media])
            ->assertOk()
            ->assertSee($app['url']->route('dashboard'))
            ->assertDontSee('/admin/media?');

        Livewire::test('hata::media-picker')
            ->assertSet('linksToLibrary', false);

        Livewire::test(MediaSettingsPage::class)
            ->assertOk()
            ->assertDontSee('/admin/media-optimize')
            ->assertDontSee('/admin/media-move');
    } finally {
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});
