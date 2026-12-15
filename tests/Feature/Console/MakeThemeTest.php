<?php

use App\Models\User;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Themes\ThemeRepository;
use Hata\Themes\ThemeSettings;
use Hata\Themes\ThemeTexts;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    $this->themesRoot = sys_get_temp_dir().'/make-theme-'.Str::random(12);
    File::ensureDirectoryExists($this->themesRoot);
    config(['hata.themes.path' => $this->themesRoot]);

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->themesRoot);
});

/**
 * The files of a generated theme, relative to its folder, sorted.
 *
 * @return list<string>
 */
function starterFiles(string $folder): array
{
    return collect(File::allFiles($folder, true))
        ->map(fn (SplFileInfo $file) => str_replace('\\', '/', Str::after($file->getPathname(), $folder.DIRECTORY_SEPARATOR)))
        ->sort()
        ->values()
        ->all();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function starterRecord(string $type, string $title, array $attributes = []): Entry
{
    $slug = Str::slug($title);

    return Entry::factory()->published()->create(['type' => $type, 'title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

test('it writes the starter theme and prints the next steps', function () {
    $this->artisan('hata:theme', ['key' => 'my-site'])
        ->expectsOutputToContain('themes')
        ->expectsOutputToContain('Admin > Themes')
        ->assertSuccessful();

    $folder = $this->themesRoot.'/my-site';

    expect(starterFiles($folder))->toBe([
        'assets/css/theme.css',
        'entry.blade.php',
        'errors/404.blade.php',
        'home.blade.php',
        'lang/en/trans.php',
        'lang/uk/trans.php',
        'layouts/main.blade.php',
        'list.blade.php',
        'partials/article.blade.php',
        'partials/fields.blade.php',
        'partials/footer.blade.php',
        'partials/header.blade.php',
        'partials/pagination.blade.php',
        'partials/record-card.blade.php',
        'src/Theme.php',
        'templates/wide.blade.php',
        'term.blade.php',
        'theme.php',
    ]);

    foreach (['theme.php', 'src/Theme.php', 'lang/en/trans.php', 'lang/uk/trans.php'] as $php) {
        exec('php -l '.escapeshellarg($folder.'/'.$php).' 2>&1', $output, $status);
        expect($status)->toBe(0);
    }

    expect(file_get_contents($folder.'/src/Theme.php'))->toContain('namespace Themes\MySite;')
        ->and(file_get_contents($folder.'/layouts/main.blade.php'))
        ->toContain('@hataHead')
        ->toContain("@include('hata::partials.site.theme-preview-strip')")
        ->toContain("theme_asset('css/theme.css')");

    foreach (starterFiles($folder) as $file) {
        expect(file_get_contents($folder.'/'.$file))->not->toContain('wire:')->not->toContain('flux:')->not->toContain('livewire');
    }
});

test('the generated manifest loads unbroken, with its settings and template', function () {
    $this->artisan('hata:theme', ['key' => 'my-site', '--name' => 'Our "Site"'])->assertSuccessful();

    $theme = app(ThemeRepository::class)->find('my-site');

    expect($theme)->not->toBeNull()
        ->and($theme->broken)->toBeNull()
        ->and($theme->name)->toBe('Our "Site"')
        ->and($theme->class)->toBe('Themes\MySite\Theme')
        ->and($theme->templatesFor('pages'))->toHaveKey('wide')
        ->and($theme->templatesFor('posts'))->toHaveKey('wide')
        ->and(array_values(array_map(fn ($field) => $field->name, $theme->settings)))->toBe(['scheme', 'accent', 'footer_text'])
        ->and($theme->settingTabs)->toBe([
            'look' => ['label' => 'theme::trans.tabs.look', 'icon' => 'swatch', 'fields' => ['scheme', 'accent']],
            'footer' => ['label' => 'theme::trans.tabs.footer', 'icon' => 'bars-3-bottom-left', 'fields' => ['footer_text']],
        ])
        ->and((new ThemeTexts)->text($theme, 'theme::trans.tabs.look'))->toBe('Look')
        ->and((new ThemeTexts)->text($theme, 'theme::trans.tabs.footer'))->toBe('Footer')
        ->and($theme->setting('scheme'))->toBeInstanceOf(Select::class)
        ->and($theme->setting('accent'))->toBeInstanceOf(ColorPicker::class)
        ->and($theme->setting('footer_text'))->toBeInstanceOf(Textarea::class)
        ->and($theme->setting('footer_text')->isTranslatable)->toBeTrue()
        ->and(array_keys($theme->setting('scheme')->options))->toBe(['light', 'dark'])
        ->and(app(ThemeViews::class)->coverage($theme))->each->toBeTrue()
        ->and($theme->positions)->toBe(['header' => 'theme::trans.positions.header', 'footer' => 'theme::trans.positions.footer'])
        ->and($theme->positionLabels())->toBe(['header' => 'Header', 'footer' => 'Footer']);
});

test('the name defaults to the key in title case', function () {
    $this->artisan('hata:theme', ['key' => 'my-site'])->assertSuccessful();

    expect(app(ThemeRepository::class)->find('my-site')->name)->toBe('My Site');
});

describe('with the generated theme active', function () {
    beforeEach(function () {
        app(ContentTypes::class)
            ->register(new ProductsType)
            ->register(new PostsType)
            ->register(new CategoriesType)
            ->register(new TagsType)
            ->register(new TextBlock)
            ->register(new MenuBlock);

        $this->artisan('hata:theme', ['key' => 'starter'])->assertSuccessful();
        app(SiteSettings::class)->put(['theme' => 'starter']);

        // Livewire remembers between tests that a component was rendered and would inject its assets
        Livewire::flushState();
    });

    it('draws every kind of page with its own markup and stylesheet', function () {
        starterRecord('pages', 'About us', ['body' => '<p>We make things.</p>']);
        $category = starterRecord('categories', 'News');
        $post = starterRecord('posts', 'Hello world', ['excerpt' => 'The first post.']);
        $post->terms()->attach($category);

        $pages = [
            '/' => 'data-test="starter-home"',
            '/about-us' => 'We make things.',
            '/posts' => 'Hello world',
            '/categories/news' => 'Hello world',
            '/posts/hello-world' => 'href="'.$category->url().'"',
        ];

        foreach ($pages as $uri => $text) {
            $this->get($uri)->assertOk()
                ->assertSee('class="site-header"', escape: false)
                ->assertSee('/themes/starter/css/theme.css?v=', escape: false)
                ->assertSee($text, escape: false)
                ->assertDontSee('wire:', escape: false)
                ->assertDontSee('livewire', escape: false);
        }

        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('class="site-header"', escape: false)
            ->assertSee('/themes/starter/css/theme.css?v=', escape: false)
            ->assertSee('data-test="starter-404"', escape: false)
            ->assertSee('<title>Page not found - ', escape: false);
    });

    it('prints a record\'s own fields', function () {
        starterRecord('products', 'Mug', ['fields' => ['subtitle' => 'Handmade in Lviv', 'price' => 5, 'size' => 'l', 'featured' => true]]);

        $this->get('/products/mug')->assertOk()
            ->assertSee('data-test="entry-fields"', escape: false)
            ->assertSee('<dt>Subtitle</dt>', escape: false)
            ->assertSee('Handmade in Lviv')
            ->assertSee('Large');

        // a malformed stored date is printed as it is, never an error
        starterRecord('products', 'Cup', ['fields' => ['released' => 'someday']]);
        $this->get('/products/cup')->assertOk()->assertSee('someday');
    });

    it('prints the home record on the home, else the site name with the hint for its editor', function () {
        $this->useHomeType();
        seedRolesAndPermissions();

        $this->actingAs(User::factory()->withPermissions(['admin.access', 'home.view', 'home.edit'])->create())
            ->get('/')->assertOk()
            ->assertSee('data-test="starter-home"', escape: false)
            ->assertSee('class="hero__title"', escape: false)
            ->assertSee('data-test="home-hint"', escape: false)
            ->assertSee(app(ContentTypes::class)->home()->getUrl('index', ['locale' => 'en']), escape: false);

        homeRecord('en', ['title' => 'Welcome home', 'body' => '<p>Glad you came.</p>']);

        $this->get('/')->assertOk()->assertSee('Welcome home')->assertSee('Glad you came.')->assertDontSee('class="hero__title"', escape: false);
    });

    it('prints its settings: the scheme, the accent and the footer text per language', function () {
        $theme = app(ThemeRepository::class)->find('starter');
        app(ThemeSettings::class)->put($theme, [
            'scheme' => 'dark',
            'accent' => '#123abc',
            'footer_text' => ['en' => 'Made with care', 'uk' => 'Зроблено з турботою'],
        ]);

        $this->get('/')->assertOk()
            ->assertSee('data-scheme="dark"', escape: false)
            ->assertSee('--accent: #123abc', escape: false)
            ->assertSee('Made with care');

        $this->get('/uk')->assertOk()->assertSee('Зроблено з турботою');
    });

    it('draws the blocks placed in its header and footer, and looks the same with none', function () {
        starterRecord('pages', 'About us');

        $before = $this->get('/about-us')->assertOk()->getContent();
        expect($before)->not->toContain('hata-block')
            ->toContain('<div class="site-header__blocks"></div>')
            ->toContain('<div class="site-footer__blocks"></div>');

        $text = Entry::factory()->published()->create(['type' => 'text', 'title' => 'Notice', 'body' => '<p>Open on Sundays.</p>']);
        $menu = Entry::factory()->published()->create(['type' => 'menu', 'title' => 'Main menu', 'fields' => [
            'items' => [['id' => 'a', 'label' => 'Start', 'link' => ['kind' => 'home'], 'children' => []]],
        ]]);

        foreach (['footer' => $text, 'header' => $menu] as $position => $block) {
            BlockPlacement::query()->create(['entry_group_id' => $block->entry_group_id, 'position' => $position, 'visibility' => 'all']);
        }

        $html = $this->get('/about-us')->assertOk()->getContent();

        expect(Str::between($html, '<div class="site-footer__blocks">', '</footer>'))
            ->toContain('hata-block-text')
            ->toContain('<p>Open on Sundays.</p>')
            ->and(Str::between($html, '<div class="site-header__blocks">', '</header>'))
            ->toContain('hata-block-menu')
            ->toContain('aria-label="Main menu"')
            ->toContain('>Start</a>');
    });

    it('uses the default accent and the light scheme without settings', function () {
        $this->get('/')->assertOk()
            ->assertSee('data-scheme="light"', escape: false)
            ->assertSee('--accent: #0f766e', escape: false);
    });
});

test('it refuses an existing folder and a key that is not a key, writing nothing', function () {
    $this->artisan('hata:theme', ['key' => 'my-site'])->assertSuccessful();
    file_put_contents($this->themesRoot.'/my-site/theme.php', 'mine');

    $this->artisan('hata:theme', ['key' => 'my-site'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();
    expect(file_get_contents($this->themesRoot.'/my-site/theme.php'))->toBe('mine');

    foreach (['Bad_Key', 'Nyam', '..', 'a/b', '2024', '1st-theme', 'a--b'] as $key) {
        $this->artisan('hata:theme', ['key' => $key])->assertFailed();
    }

    expect(File::directories($this->themesRoot))->toBe([$this->themesRoot.'/my-site'])
        ->and(File::files($this->themesRoot))->toBe([]);
});

test('a failed write leaves nothing behind, so a retry works', function () {
    chmod($this->themesRoot, 0555);

    try {
        $this->artisan('hata:theme', ['key' => 'my-site'])
            ->expectsOutputToContain('could not')
            ->assertFailed();

        expect(scandir($this->themesRoot))->toBe(['.', '..']);
    } finally {
        chmod($this->themesRoot, 0755);
    }

    $this->artisan('hata:theme', ['key' => 'my-site'])->assertSuccessful();
    expect(app(ThemeRepository::class)->find('my-site')?->broken)->toBeNull()
        ->and(scandir($this->themesRoot))->toBe(['.', '..', 'my-site']);
});

test('a language code with a region gets a lang folder the translator loads', function () {
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'pt-br', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->artisan('hata:theme', ['key' => 'starter'])->assertSuccessful();
    $file = $this->themesRoot.'/starter/lang/pt-br/trans.php';
    expect($file)->toBeFile();
    file_put_contents($file, str_replace("'Skip to content'", "'Pular para o conteudo'", (string) file_get_contents($file)));

    app(SiteSettings::class)->put(['theme' => 'starter']);

    $this->get('/pt-br')->assertOk()->assertSee('Pular para o conteudo');
    $this->get('/')->assertOk()->assertSee('Skip to content');
});
