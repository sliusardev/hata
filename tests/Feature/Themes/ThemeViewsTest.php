<?php

use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\Types\CategoriesType;
use Hata\Support\Content\Types\PostsType;
use Hata\Support\Content\Types\TagsType;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\BrandsType;
use Tests\Fixtures\ProductsType;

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

    it('chooses the theme home, with the chosen page or without one', function () {
        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('data-test="hata-intro"', escape: false);

        $page = publicRecord('pages', 'Welcome home');
        config(['hata.content.home_page' => $page->id]);

        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertSee('<h1>Welcome home</h1>', escape: false);
    });

    it('costs no query more than the built-in views', function () {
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

it('tells which kinds of page a theme has its own view for, without putting it in use', function () {
    $views = app(ThemeViews::class);
    $repository = app(ThemeRepository::class);

    expect($views->coverage($repository->find('partial')))
        ->toBe(['entry' => true, 'list' => false, 'term' => false, 'home' => false, 'error' => false])
        ->and($views->coverage($repository->find('full')))
        ->toBe(['entry' => true, 'list' => true, 'term' => true, 'home' => true, 'error' => false])
        ->and(array_key_exists('theme', View::getFinder()->getHints()))->toBeFalse();
});
