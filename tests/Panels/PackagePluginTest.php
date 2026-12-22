<?php

use Acme\Reviews\Models\Review;
use Acme\Reviews\Pages\ReviewsSettingsPage;
use Acme\Reviews\Resources\RepliesRelationManager;
use Acme\Reviews\Resources\ReviewResource;
use Acme\Reviews\ReviewsPlugin;
use Acme\Reviews\ReviewsServiceProvider;
use App\Hata\Panels\PartnerPanelProvider;
use App\Models\User;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\Panel;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\Fixtures\Panels\ReviewsAdminPanelProvider;
use Tests\TestCase;

/**
 * A site that installed the test package (`workbench/packages/reviews`), its admin given, signed in as a super admin.
 *
 * @param  class-string<AdminPanelProvider>  $admin
 */
function withReviews(TestCase $case, string $admin, Closure $test): void
{
    withBootConfig($case, ['hata.panels' => [$admin, PartnerPanelProvider::class]], function () use ($case, $test): void {
        seedRolesAndPermissions();
        $case->actingAs(User::factory()->withRole('super-admin')->create());

        $test();
    }, [ReviewsServiceProvider::class]);
}

it('shows a package\'s menu group, widget, resource and page in the panel, labelled from its own files', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        Review::query()->create(['author' => 'Olena', 'rating' => 5]);

        $this->get('/admin')->assertOk()->assertSee('Customer reviews')->assertSee('Stars report')->assertSee('Reviews in total');

        $this->get('/admin/resources/reviews')->assertOk()
            ->assertSeeInOrder(['Reviews', 'Written by', 'Stars', 'Olena'])
            ->assertSee('Shown on the site')
            ->assertSee('Approve it')
            ->assertDontSee('acme-reviews::')
            ->assertDontSee('hata_resources.');

        $this->get('/admin/reviews-report')->assertOk()->assertSee('Stars given')->assertSee('How many')->assertDontSee('hata_pages.');
    });
});

it('labels a package\'s form, its rules and its relation manager from its own files', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        $review = Review::query()->create(['author' => 'Olena', 'rating' => 5]);

        $this->get("/admin/resources/reviews/{$review->id}/edit")->assertOk()
            ->assertSee('Written by')
            ->assertSee('Our answers')
            ->assertDontSee('hata_resources.');

        Livewire::test(RepliesRelationManager::class, ['ownerResource' => 'reviews', 'ownerKey' => $review->id])
            ->callAction('create', ['body' => ''])
            ->assertSee('Answer text')
            ->assertHasErrors()
            ->assertDontSee('hata_resources.');
    });
});

it('labels a package\'s permissions from its own files, registered by its resource and page alone', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        $permissions = app(PermissionRegistry::class);

        expect($permissions->groupLabel('reviews'))->toBe('Customer reviews')
            ->and($permissions->permissionLabel('reviews.edit'))->toBe('Edit reviews')
            ->and($permissions->permissionLabel('reviews-report.view'))->toBe('See the stars report');
    });
});

it('puts a package\'s settings page among the site settings and stores its key', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        $this->get('/admin/settings/reviews')->assertOk()->assertSee('Reviews on the site')->assertSee('Reviews on a page');

        Livewire::test(ReviewsSettingsPage::class)
            ->assertSet('data.acme_reviews_per_page', 10)
            ->set('data.acme_reviews_per_page', 25)
            ->call('save')
            ->assertHasNoErrors();

        expect(app(SiteSettings::class)->stored()['acme_reviews_per_page'] ?? null)->toEqual(25);
    });
});

it('speaks the user\'s language, and lets the site change one line of the package', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        app()->setLocale('uk');
        $resource = new ReviewResource;

        expect($resource->pluralModelLabel())->toBe('Відгуки')
            ->and($resource->translationKey('fields.author'))->toBe('acme-reviews::resources.reviews.fields.author');

        // what `lang/vendor/acme-reviews/uk/resources.php` of a site does
        $vendor = storage_path('lang-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists("{$vendor}/vendor/acme-reviews/uk");
        File::put("{$vendor}/vendor/acme-reviews/uk/resources.php", "<?php return ['reviews' => ['plural' => 'Думки гостей']];");
        app('translation.loader')->addPath($vendor);
        app('translator')->setLoaded([]);

        expect($resource->pluralModelLabel())->toBe('Думки гостей')
            ->and($resource->modelLabel())->toBe('Відгук');
    });
});

it('shows nothing of a package that is installed but not listed', function () {
    withReviews($this, AdminPanelProvider::class, function () {
        $this->get('/admin')->assertOk()->assertDontSee('Customer reviews')->assertDontSee('Reviews in total');
        $this->get('/admin/resources/reviews')->assertNotFound();

        expect(Route::has('admin.pages.reviews-report'))->toBeFalse()
            ->and(app(PermissionRegistry::class)->has('reviews.view'))->toBeFalse();
    });
});

it('takes a plugin\'s settings per panel', function () {
    $with = (new Panel)->id('one')->plugins([ReviewsPlugin::make()]);
    $without = (new Panel)->id('two')->plugins([ReviewsPlugin::make()->withoutWidgets()]);

    expect($with->getWidgets())->toHaveCount(1)
        ->and($without->getWidgets())->toBe([])
        ->and($without->getResources())->toBe($with->getResources());
});

it('lists the plugins of each panel in hata:admin, and no heading for a panel without one', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        $this->withoutMockingConsoleOutput()->artisan('hata:admin');

        expect(Artisan::output())->toContain('Plugins of the panel [admin]')
            ->toContain(ReviewsPlugin::class)
            ->not->toContain('Plugins of the panel [partners]');
    });
});

it('lets a theme replace a view of a package\'s own public route', function () {
    useThemesFolder(['shopfront' => "<?php return ['name' => 'Shopfront'];", 'plain' => "<?php return ['name' => 'Plain'];"]);
    File::ensureDirectoryExists(config('hata.themes.path').'/shopfront/reviews');
    File::put(config('hata.themes.path').'/shopfront/reviews/index.blade.php', 'Theme: {{ $count }}');
    $own = storage_path('views-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($own);
    File::put("{$own}/index.blade.php", 'Package: {{ $count }}');
    View::addNamespace('acme-reviews', $own);
    Route::localized(fn () => Route::get('our-reviews', fn () => view(theme_view('reviews.index', 'acme-reviews::index'), ['count' => 3])));

    $this->get('/our-reviews')->assertOk()->assertSee('Package: 3');

    app(SiteSettings::class)->put(['theme' => 'plain']);
    $this->get('/our-reviews')->assertOk()->assertSee('Package: 3');

    app(SiteSettings::class)->put(['theme' => 'shopfront']);
    $this->get('/our-reviews')->assertOk()->assertSee('Theme: 3');
});

it('shows a package\'s feature on the Features page, declared by its own provider', function () {
    withReviews($this, ReviewsAdminPanelProvider::class, function () {
        $this->get('/admin/features')->assertOk()
            ->assertSeeInOrder(['data-test="feature-group-reviews"', 'Customer reviews', 'Ask for a review'], false)
            ->assertDontSee('acme-reviews::');

        expect(hata_feature('ask-for-review'))->toBeTrue();
    });
});
