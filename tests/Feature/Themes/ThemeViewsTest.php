<?php

use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Resources\ResourcePage;
use Hata\Support\Resources\ResourceRecord;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\BrandsType;
use Tests\Fixtures\Content\PromoHomeType;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\LandingResource;

beforeEach(function () {
    app(ContentTypes::class)
        ->register(new ProductsType)
        ->register(new BrandsType)
        ->register(new PostsType)
        ->register(new CategoriesType)
        ->register(new TagsType);
});

function themeForViews(string $key): void
{
    app(SiteSettings::class)->put(['theme' => $key]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function publicRecord(string $type, string $title, array $attributes = []): Entry
{
    $slug = Str::slug($title);

    return Entry::factory()->published()->create(['type' => $type, 'title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

/**
 * How many queries a request makes.
 */
function queriesOfRequest(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

describe('a theme that covers every page', function () {
    beforeEach(fn () => themeForViews('full'));

    it('chooses the type template, then the theme entry, for records', function () {
        publicRecord('pages', 'About us');
        publicRecord('products', 'Mug', ['fields' => ['price' => 5]]);

        $this->get('/about-us')->assertOk()->assertSee('THEME full: types/pages/entry')->assertSee('<h1>About us</h1>', escape: false);
        $this->get('/products/mug')->assertOk()->assertSee('THEME full: entry')->assertSee('<h1>Mug</h1>', escape: false);
    });

    it('chooses the type list, then the theme list', function () {
        publicRecord('products', 'Mug', ['fields' => ['price' => 5]]);
        publicRecord('posts', 'Hello');

        $this->get('/products')->assertOk()->assertSee('THEME full: types/products/list')->assertSee('<h1>Products</h1>', escape: false);
        $this->get('/posts')->assertOk()->assertSee('THEME full: list');
    });

    it('chooses the taxonomy template, then the theme term', function () {
        publicRecord('brands', 'Acme');
        publicRecord('tags', 'News');

        $this->get('/brands/acme')->assertOk()->assertSee('THEME full: terms/brands')->assertSee('<h1>Acme</h1>', escape: false);
        $this->get('/tags/news')->assertOk()->assertSee('THEME full: term')->assertSee('<h1>News</h1>', escape: false);
    });

    it('chooses the theme home, with the home record and its type\'s data or without one', function () {
        $this->useHomeType(PromoHomeType::class);

        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertSee('<h1></h1>', escape: false)
            ->assertDontSee('Promo for')
            ->assertDontSee('data-test="hata-intro"', escape: false);

        homeRecord('en', ['title' => 'Welcome home']);

        $this->get('/')->assertOk()
            ->assertSee('THEME full: home')
            ->assertSee('<h1>Welcome home</h1>', escape: false)
            ->assertSee('<p>Promo for Welcome home</p>', escape: false)
            ->assertSee('<meta property="og:title" content="Share Welcome home">', escape: false);
    });

    it('draws a home record with Hata\'s record view when the theme has no home view', function () {
        $this->useHomeType();
        themeForViews('partial');
        homeRecord('en', ['title' => 'Welcome home', 'body' => '<p>Glad you came.</p>']);

        $this->get('/')->assertOk()->assertSee('THEME partial: entry')->assertSee('<h1>Welcome home</h1>', escape: false);

        app(SiteSettings::class)->put(['theme' => null]);

        $this->get('/')->assertOk()->assertSee('Welcome home')->assertSee('Glad you came.')->assertDontSee('data-test="hata-intro"', escape: false);
    });

    it('indexes the theme home while no home record exists, and keeps Hata\'s introduction out', function () {
        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('name="robots" content="noindex', escape: false);

        themeForViews('partial');

        $this->get('/')->assertOk()->assertSee('data-test="hata-intro"', escape: false)->assertSee('name="robots" content="noindex', escape: false);
    });

    it('costs no query more than the built-in views', function () {
        // with a block placed and its type on: a theme whose views print no position still costs nothing
        app(ContentTypes::class)->register(new TextBlock);
        $block = publicRecord('text', 'Footer note');
        BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => 'footer']);
        publicRecord('pages', 'About us', ['body' => '<p>Text</p>']);

        $this->get('/about-us')->assertOk()->assertSee('THEME full: types/pages/entry');
        $withTheme = queriesOfRequest(fn () => $this->get('/about-us')->assertOk()->assertSee('THEME full: types/pages/entry'));

        themeForViews('');
        $this->get('/about-us')->assertOk()->assertDontSee('THEME full');
        $withoutTheme = queriesOfRequest(fn () => $this->get('/about-us')->assertOk()->assertDontSee('THEME full'));

        expect($withTheme)->toBe($withoutTheme);
    });
});

it('falls back to the built-in views for what a theme leaves out', function () {
    themeForViews('partial');
    publicRecord('products', 'Mug', ['fields' => ['price' => 5]]);

    $this->get('/products/mug')->assertOk()->assertSee('THEME partial: entry')->assertSee('<h1>Mug</h1>', escape: false);
    $this->get('/products')->assertOk()
        ->assertDontSee('THEME partial')
        ->assertSee('<h1 class="text-3xl', escape: false)
        ->assertSee('data-test="record-cards"', escape: false);
});

it('renders the built-in views without a theme and with a broken one', function (string $key) {
    themeForViews($key);
    publicRecord('pages', 'About us');
    publicRecord('brands', 'Acme');

    $this->get('/about-us')->assertOk()->assertDontSee('THEME')->assertSee('<h1 class="text-3xl', escape: false);
    $this->get('/brands/acme')->assertOk()->assertDontSee('THEME')->assertSee('<h1 class="text-3xl', escape: false);
    $this->get('/')->assertOk()->assertDontSee('THEME')->assertSee('data-test="hata-intro"', escape: false);
})->with(['no theme' => '', 'broken' => 'broken', 'missing' => 'missing']);

it('answers with the built-in view when a theme view throws while rendering', function () {
    useThemesFolder(['render-fails' => "<?php\n\nreturn ['name' => 'Render fails'];\n"]);
    File::put(config('hata.themes.path').'/render-fails/entry.blade.php', "<p>THEME render-fails</p>\n@include('theme::partials.missing')\n");
    themeForViews('render-fails');
    publicRecord('pages', 'About us');
    Log::spy();

    $this->get('/about-us')->assertOk()
        ->assertDontSee('THEME render-fails')
        ->assertSee('<h1 class="text-3xl', escape: false)
        ->assertSeeText('About us');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'Theme "render-fails" could not render theme::entry'));
});

it('keeps Hata\'s introduction out of the index when it stands in for a theme home that throws', function () {
    useThemesFolder(['home-fails' => "<?php\n\nreturn ['name' => 'Home fails'];\n"]);
    File::put(config('hata.themes.path').'/home-fails/home.blade.php', "<p>THEME home-fails</p>\n@include('theme::partials.missing')\n");
    themeForViews('home-fails');

    $this->get('/')->assertOk()
        ->assertDontSee('THEME home-fails')
        ->assertSee('data-test="hata-intro"', escape: false)
        ->assertSee('name="robots" content="noindex', escape: false);
});

it('tells which kinds of page a theme has its own view for, without putting it in use', function () {
    $views = app(ThemeViews::class);
    $repository = app(ThemeRepository::class);

    expect($views->coverage($repository->find('partial')))
        ->toBe(['entry' => true, 'list' => false, 'term' => false, 'home' => false, 'error' => false, 'resource' => true])
        ->and($views->coverage($repository->find('full')))
        ->toBe(['entry' => true, 'list' => true, 'term' => true, 'home' => true, 'error' => true, 'resource' => true])
        ->and(array_key_exists('theme', View::getFinder()->getHints()))->toBeFalse();
});

it('counts the resource pages covered when the theme has the views of every public resource', function () {
    $views = app(ThemeViews::class);
    $repository = app(ThemeRepository::class);
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new CatalogItemResource);

    // `full` has the items' show, but not the sections' show and list
    expect($views->coverage($repository->find('full'))['resource'])->toBeFalse();
});

it('needs no list view of a resource at the root in every language it has', function (array $bases, bool $covered) {
    app(Resources::class)->register(new class($bases) extends LandingResource
    {
        /**
         * @param  array<string, string>  $bases
         */
        public function __construct(private readonly array $bases) {}

        public function key(): string
        {
            return 'landings';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::base($this->bases)->nestedIn('parent');
        }
    });
    useThemesFolder(['root-only' => "<?php\n\nreturn ['name' => 'Root only'];\n"]);
    File::ensureDirectoryExists(config('hata.themes.path').'/root-only/resources/landings');
    File::put(config('hata.themes.path').'/root-only/resources/landings/show.blade.php', 'Landing');

    expect(app(ThemeViews::class)->coverage(app(ThemeRepository::class)->find('root-only'))['resource'])->toBe($covered);
})->with([
    'root in every language' => [['uk' => '', 'en' => ''], true],
    'a base in one language' => [['uk' => '', 'en' => 'landings'], false],
]);

/**
 * A theme in a temporary themes folder with the given views (name => Blade source).
 *
 * @param  array<string, string>  $views
 */
function themeWithViews(string $key, array $views): void
{
    useThemesFolder([$key => "<?php\n\nreturn ['name' => 'Temporary'];\n"]);

    foreach ($views as $name => $source) {
        $file = config('hata.themes.path')."/{$key}/".str_replace('.', '/', $name).'.blade.php';
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $source);
    }

    themeForViews($key);
}

describe('deliberate HTTP responses from a theme view', function () {
    it('answers an abort with its status, without falling back or logging', function () {
        themeWithViews('aborts', ['entry' => "<p>THEME aborts</p>\n@php abort(404) @endphp\n"]);
        publicRecord('pages', 'About us');
        Log::spy();

        $this->get('/about-us')->assertNotFound()->assertDontSee('<h1 class="text-3xl', escape: false);

        Log::shouldNotHaveReceived('warning');
    });

    it('answers the response of an HttpResponseException', function () {
        themeWithViews('redirects', ['entry' => "@php throw new \\Illuminate\\Http\\Exceptions\\HttpResponseException(redirect('/elsewhere')) @endphp\n"]);
        publicRecord('pages', 'About us');

        $this->get('/about-us')->assertRedirect('/elsewhere');
    });
});

it('puts the head back as it was before a theme view that changed it and then threw', function () {
    themeWithViews('meta-fails', ['entry' => "@php app(\\Hata\\Support\\Seo\\PageMeta::class)->setTitle('Theme title')->setNoindex(true) @endphp\n@include('theme::partials.missing')\n"]);
    publicRecord('pages', 'About us');

    $this->get('/about-us')->assertOk()
        ->assertSee('<h1 class="text-3xl', escape: false)
        ->assertDontSee('Theme title')
        ->assertDontSee('noindex');
});

it('counts only status views in errors/ as error coverage, whatever the themes path holds', function () {
    $path = sys_get_temp_dir().'/hata-[themes]*-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists("{$path}/with-errors/errors");
    File::ensureDirectoryExists("{$path}/notes-only/errors");
    File::put("{$path}/with-errors/theme.php", "<?php\n\nreturn ['name' => 'With errors'];\n");
    File::put("{$path}/with-errors/errors/404.blade.php", 'Not found');
    File::put("{$path}/notes-only/theme.php", "<?php\n\nreturn ['name' => 'Notes only'];\n");
    File::put("{$path}/notes-only/errors/404.txt", 'Not a view');
    config(['hata.themes.path' => $path]);
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));

    $repository = app(ThemeRepository::class);

    expect(app(ThemeViews::class)->coverage($repository->find('with-errors'))['error'])->toBeTrue()
        ->and(app(ThemeViews::class)->coverage($repository->find('notes-only'))['error'])->toBeFalse();
});

it('keeps a site override of the built-in view without a theme', function () {
    $path = sys_get_temp_dir().'/hata-views-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists("{$path}/vendor/hata/site");
    File::put("{$path}/vendor/hata/site/entry.blade.php", '<p>SITE override: {{ $entry->title }}</p>');
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));
    // where loadViewsFrom() puts resources/views/vendor/hata: ahead of the package's own views
    View::prependNamespace('hata', "{$path}/vendor/hata");
    publicRecord('pages', 'About us');

    $this->get('/about-us')->assertOk()->assertSee('SITE override: About us');
});

it('draws a theme home through a term chain when the record is a term', function () {
    themeWithViews('terms-only', ['term' => '<p>THEME terms-only: term {{ $entry->title }}</p>']);
    $acme = publicRecord('brands', 'Acme');

    expect(app(ThemeViews::class)->home($acme, 'hata::site.home'))->toBe('theme::term')
        ->and(app(ResourcePage::class)->show(new ResourceRecord($acme->type(), $acme, true), preview: false, languageOff: false, viewer: null, home: true)->getContent())
        ->toContain('THEME terms-only: term Acme');
});
