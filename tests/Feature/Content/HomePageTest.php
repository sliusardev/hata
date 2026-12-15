<?php

use App\Models\User;
use Hata\Events\PublicPageResolved;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceRecord;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'uk', 'active' => true], ['code' => 'en', 'active' => true]],
        'content_default_locale' => 'uk',
    ]);
});

function homeUrl(string $locale = 'uk'): string
{
    return app(ContentLocales::class)->route('home', [], $locale);
}

/**
 * @return array{0: Entry, 1: Entry} the uk home record and its published en translation
 */
function homeRecords(): array
{
    return [
        homeRecord('uk', ['title' => 'Ласкаво просимо', 'body' => '<p>Ми робимо дахи.</p>']),
        homeRecord('en', ['title' => 'Welcome', 'body' => '<p>We build roofs.</p>']),
    ];
}

/**
 * @param  list<string>  $tables
 */
function homeQueries(Closure $request, array $tables): int
{
    $count = 0;

    DB::listen(function (QueryExecuted $query) use (&$count, $tables): void {
        $count += array_any($tables, fn (string $table): bool => (bool) preg_match('/["`\s]'.$table.'["`\s]/', $query->sql)) ? 1 : 0;
    });

    $request();

    return $count;
}

function homePageEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'home.view', 'home.edit'])->create();
}

function homeFormUrl(string $locale): string
{
    return app(ContentTypes::class)->home()->getUrl('index', ['locale' => $locale]);
}

describe('with the home type off', function () {
    beforeEach(fn () => seedRolesAndPermissions());

    it('shows the Hata introduction without a hint and without a query on entries', function () {
        $count = homeQueries(fn () => $this->actingAs(User::factory()->withRole('super-admin')->create())->get('/')->assertOk()
            ->assertSee('data-test="hata-intro"', escape: false)
            ->assertDontSee('data-test="home-hint"', escape: false), ['entries']);

        expect($count)->toBe(0);
    });
});

describe('the Hata introduction, while no home record exists', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('has the site name as its title and the description of the language in the head, and is not indexed', function () {
        app(SiteSettings::class)->put(['site_description' => ['uk' => 'Дахи під ключ']]);

        $this->get('/')->assertOk()
            ->assertSee('<title>'.config('app.name').'</title>', escape: false)
            ->assertSee('<meta name="description" content="Дахи під ключ">', escape: false)
            ->assertSee('<meta name="robots" content="noindex">', escape: false)
            ->assertDontSee('rel="canonical"', escape: false)
            ->assertDontSeeText('Дахи під ключ')
            ->assertDontSee('data-test="home-hint"', escape: false);
    });

    it('introduces Hata in the language of the address, with the admin link only for users with admin access', function () {
        $this->get('/')->assertOk()
            ->assertSee('data-test="hata-intro"', escape: false)
            ->assertSeeText('Ваш сайт готовий.')
            ->assertSeeText(__('hata::content.public.home.docs', [], 'uk'))
            ->assertSeeText(__('hata::content.public.home.next', [], 'uk'))
            ->assertDontSeeText('Відкрити адмінку')
            ->assertDontSee('data-test="home-admin-link"', escape: false);

        $this->get('/en/')->assertOk()
            ->assertSeeText('Your site is ready.')
            ->assertDontSee('href="'.route('admin.dashboard').'"', escape: false);

        $this->actingAs(User::factory()->create())->get('/en/')->assertOk()
            ->assertDontSeeText('Open the admin')
            ->assertDontSee('href="'.route('admin.dashboard').'"', escape: false);

        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create())->get('/en/')->assertOk()
            ->assertSeeText('Open the admin')
            ->assertSee('href="'.route('admin.dashboard').'"', escape: false)
            ->assertDontSee('data-test="home-hint"', escape: false);
    });

    it('shows a user who may edit the home page the hint to fill it in, linking to its form in the language', function () {
        $this->actingAs(homePageEditor())->get('/en/')->assertOk()
            ->assertSee('data-test="home-hint"', escape: false)
            ->assertSee('class="hata-strip hata-strip--home-hint ', escape: false)
            ->assertSeeText(__('hata::content.public.home.fill', [], 'en'))
            ->assertSee('href="'.e(homeFormUrl('en')).'"', escape: false);

        $this->actingAs(User::factory()->withPermissions(['admin.access', 'settings.edit', 'home.view'])->create())->get('/')->assertOk()
            ->assertDontSee('data-test="home-hint"', escape: false);
        // the hint's link is the admin's: a user who may not open the admin sees none
        $this->actingAs(User::factory()->withPermissions(['home.view', 'home.edit'])->create())->get('/en/')->assertOk()
            ->assertDontSee('data-test="home-hint"', escape: false);
    });
});

describe('the plain home, where a home record exists but none is public in the language', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('shows the site name and the description of the language, indexed, without the introduction', function () {
        app(SiteSettings::class)->put(['site_description' => ['en' => 'Roofs, turnkey']]);
        homeRecord('uk', ['title' => 'Ласкаво просимо']);

        $this->get('/en/')->assertOk()
            ->assertSee('data-test="home-plain"', escape: false)
            ->assertSee('<h1', escape: false)
            ->assertSeeText(config('app.name'))
            ->assertSeeText('Roofs, turnkey')
            ->assertSee('<link rel="canonical" href="'.homeUrl('en').'">', escape: false)
            ->assertSee('<meta property="og:type" content="website">', escape: false)
            ->assertDontSee('noindex', escape: false)
            ->assertDontSee('data-test="hata-intro"', escape: false)
            ->assertDontSeeText('Hata CMF')
            ->assertDontSee('data-test="home-hint"', escape: false);
    });

    it('is shown where the record is a draft or scheduled, with the other hint for an editor and none for a guest', function () {
        [, $en] = homeRecords();
        $en->update(['status' => 'draft']);

        $this->get('/en/')->assertOk()
            ->assertSee('data-test="home-plain"', escape: false)
            ->assertDontSee('We build roofs')
            ->assertDontSee('data-test="home-hint"', escape: false);

        $this->actingAs(homePageEditor())->get('/en/')->assertOk()
            ->assertSeeText(__('hata::content.public.home.unpublished', [], 'en'))
            ->assertSee('href="'.e(homeFormUrl('en')).'"', escape: false);

        $en->update(['status' => 'published', 'published_at' => now()->addDay()]);

        $this->get('/en/')->assertOk()->assertSee('data-test="home-plain"', escape: false)->assertDontSee('We build roofs');
        $this->get('/')->assertOk()->assertSee('Ми робимо дахи');
    });

    it('is shown everywhere while every home record is a draft', function () {
        homeRecord('uk', ['status' => 'draft', 'published_at' => null, 'body' => '<p>Ми робимо дахи.</p>']);

        $this->get('/')->assertOk()->assertSee('data-test="home-plain"', escape: false)->assertDontSee('Ми робимо дахи');
        $this->get('/en/')->assertOk()->assertSee('data-test="home-plain"', escape: false);
    });
});

describe('the home record', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('is shown at the address of each language, with the home address as its canonical', function () {
        homeRecords();

        $this->get('/')->assertOk()
            ->assertSeeText('Ласкаво просимо')
            ->assertSee('Ми робимо дахи')
            ->assertSee('<link rel="canonical" href="'.homeUrl().'">', escape: false)
            ->assertDontSee('noindex', escape: false)
            ->assertDontSee('data-test="hata-intro"', escape: false);

        $this->get('/en/')->assertOk()
            ->assertSeeText('Welcome')
            ->assertSee('We build roofs')
            ->assertSee('<link rel="canonical" href="'.homeUrl('en').'">', escape: false);
    });

    it('keeps the alternates at each language\'s home, and has no address of its own', function () {
        homeRecords();

        $this->get('/')
            ->assertSee('hreflang="en" href="'.homeUrl('en').'"', escape: false)
            ->assertDontSee(url('/home'), escape: false);

        $this->get('/home')->assertNotFound();
        $this->get('/en/home')->assertNotFound();
    });

    it('prints the home record\'s SEO title and description in the head', function () {
        homeRecord('uk', ['title' => 'Ласкаво просимо', 'seo_title' => 'Дахи у Львові', 'seo_description' => 'Ремонт і монтаж дахів']);

        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:title" content="Дахи у Львові">', escape: false)
            ->assertSee('<meta name="description" content="Ремонт і монтаж дахів">', escape: false);
    });

    it('reflects an edited home and fresh head tags on the next request through the same router', function () {
        [$uk] = homeRecords();

        $this->get('/')->assertOk()->assertSee('Ми робимо дахи');

        $uk->update(['body' => '<p>Телефон</p>']);
        $this->get('/')->assertOk()
            ->assertSee('Телефон')
            ->assertDontSee('Ми робимо дахи')
            ->assertSee('<link rel="canonical" href="'.homeUrl().'">', escape: false);

        $uk->update(['status' => 'draft']);
        $this->get('/')->assertOk()->assertDontSee('Телефон')->assertSee('data-test="home-plain"', escape: false);
    });
});

describe('the home record\'s address', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('is the home address of its language, whatever its state, through the record, the resource and the registry', function () {
        [$uk, $en] = homeRecords();
        $en->update(['status' => 'draft']);
        $home = app(ContentTypes::class)->home();

        expect($uk->url())->toBe(homeUrl())
            ->and($uk->url(false))->toBe('/')
            ->and($uk->publicUrl('en'))->toBe(homeUrl())
            ->and($en->url())->toBe(homeUrl('en'))
            ->and((new ResourceRecord($home, $en, false))->publicUrl())->toBe(homeUrl('en'))
            ->and(app(Resources::class)->publicUrl($home, $uk))->toBe(homeUrl())
            ->and(app(Resources::class)->urlOf($home, $en))->toBe(homeUrl('en'));
    });

    it('is what a theme\'s home view and a module\'s listener read on `/`', function () {
        homeRecords();
        useThemesFolder(['addressed' => "<?php\n\nreturn ['name' => 'Addressed'];\n"]);
        File::put(config('hata.themes.path').'/addressed/home.blade.php', '<p data-test="own-url">{{ $record->url() }}</p>');
        app(SiteSettings::class)->put(['theme' => 'addressed']);

        $heard = [];
        Event::listen(PublicPageResolved::class, function (PublicPageResolved $event) use (&$heard): void {
            $heard[] = $event->record?->publicUrl();
        });

        $this->get('/en/')->assertOk()->assertSee('<p data-test="own-url">'.homeUrl('en').'</p>', escape: false);

        expect($heard)->toBe([homeUrl('en')]);
    });
});

describe('cost', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('reads the home by one entries query, and its image by one more', function () {
        $count = fn (string $path, array $tables): int => homeQueries(fn () => $this->get($path)->assertOk(), $tables);

        // the introduction: the one lookup finds no home record
        expect($count('/', ['entries']))->toBe(1)
            ->and($count('/', ['media']))->toBe(0);

        $image = Media::factory()->image()->create();
        homeRecord('uk', ['image_id' => $image->id, 'body' => '<p>Ми робимо дахи.</p>']);

        expect($count('/', ['entries']))->toBe(1)
            ->and($count('/', ['media']))->toBe(1);

        // the plain home of a language without a record: the same one query, no image
        expect($count('/en/', ['entries']))->toBe(1)
            ->and($count('/en/', ['media']))->toBe(0);
    });
});

describe('the site\'s own route for the home', function () {
    beforeEach(function () {
        $this->useHomeType();
        seedRolesAndPermissions();
    });

    it('wins over Hata\'s home, whose address stays the same', function () {
        homeRecords();

        // as a site's routes/web.php, loaded after the packages' routes; Laravel then refreshes its name lookups
        Route::get('/', fn () => 'The site home')->middleware('web');
        Route::getRoutes()->refreshNameLookups();

        $this->get('/')->assertOk()->assertSeeText('The site home')->assertDontSeeText('Ми робимо дахи.');

        expect(Route::has('home'))->toBeFalse()
            ->and(homeUrl())->toBe(url('/'));

        // the other languages' homes stay Hata's
        $this->get('/en')->assertOk()->assertSeeText('We build roofs.');

        // the record's address is still `/`, drawn by the site's route
        expect(Entry::query()->ofType('home')->where('locale', 'uk')->sole()->url())->toBe(url('/'));
    });
});
