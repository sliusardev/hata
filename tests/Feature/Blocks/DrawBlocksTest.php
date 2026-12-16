<?php

use App\Models\User;
use Hata\Blocks\BlockContext;
use Hata\Blocks\Blocks;
use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\PostsType;
use Hata\Models\BlockPlacement;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Fixtures\Content\BannersBlockType;

beforeEach(function () {
    seedRolesAndPermissions();

    app(ContentTypes::class)
        ->register(new PostsType)
        ->register(new CategoriesType)
        ->register(new TextBlock)
        ->register(new ContactsBlock)
        ->register(new SliderBlock)
        ->register(new MenuBlock)
        ->register(new BannersBlockType);

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
        'theme' => 'blocks',
    ]);
});

/**
 * A published block in English, placed (all its translations share the placement).
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $placement
 */
function drawnBlock(string $type, string $title, array $attributes = [], array $placement = []): Entry
{
    $block = Entry::factory()->published()->create(['type' => $type, 'title' => $title, ...$attributes]);

    BlockPlacement::query()->create([
        'entry_group_id' => $block->entry_group_id,
        'position' => 'footer',
        'order' => 0,
        'visibility' => 'all',
        'targets' => null,
        'fallback' => false,
        ...$placement,
    ]);

    return $block;
}

/**
 * A published record of a routable type at a path.
 *
 * @param  array<string, mixed>  $attributes
 */
function drawnPage(string $title, array $attributes = []): Entry
{
    $slug = Str::slug($title);

    return Entry::factory()->published()->create(['title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

/**
 * How many queries a request makes.
 */
function drawQueriesOf(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * The HTML a position's wrapper in the fixture theme holds.
 */
function positionHtml(string $html, string $position): string
{
    preg_match('~<(header|footer|aside|div) data-test="position-'.$position.'">(.*?)</\\1>~s', $html, $match);

    return trim((string) preg_replace('~>\s+<~', '><', $match[2] ?? 'MISSING WRAPPER'));
}

describe('drawing', function () {
    it('draws the blocks placed in a position, in their order, through the theme\'s view', function () {
        drawnPage('About us');
        drawnBlock('text', 'Second', ['body' => '<p>Two</p>'], ['order' => 2]);
        drawnBlock('text', 'First', ['body' => '<p>One</p>'], ['order' => 1]);
        drawnBlock('text', 'Third', ['body' => '<p>Three</p>'], ['order' => 2]);
        drawnBlock('text', 'Header', ['body' => '<p>Top</p>'], ['position' => 'header']);

        $html = $this->get('/about-us')->assertOk()->getContent();

        expect(positionHtml($html, 'footer'))->toBe(
            '<div class="theme-text">THEME text: First <p>One</p></div>'
            .'<div class="theme-text">THEME text: Second <p>Two</p></div>'
            .'<div class="theme-text">THEME text: Third <p>Three</p></div>'
        )->and(positionHtml($html, 'header'))->toBe('<div class="theme-text">THEME text: Header <p>Top</p></div>')
            ->and(positionHtml($html, 'sidebar'))->toBe('');
    });

    it('never prints a draft, a scheduled or a trashed block, for anyone', function () {
        drawnPage('About us');
        drawnBlock('text', 'Draft', ['status' => 'draft', 'published_at' => null]);
        drawnBlock('text', 'Scheduled', ['published_at' => now()->addDay()]);
        drawnBlock('text', 'Trashed')->delete();

        $this->get('/about-us')->assertOk()->assertDontSee('THEME text');
        $this->actingAs(User::factory()->withRole('super-admin')->create())
            ->get('/about-us')->assertOk()->assertDontSee('THEME text');
    });

    it('never prints a block of a type switched off in Site settings', function () {
        drawnPage('About us');
        drawnBlock('text', 'Footer note');
        app(SiteSettings::class)->put(['content_disabled_types' => ['text']]);

        expect(positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer'))->toBe('');
    });

    it('prints nothing for a position the theme does not declare, and keeps the block', function () {
        drawnPage('About us');
        drawnBlock('text', 'Lost', placement: ['position' => 'nowhere']);

        expect(positionHtml($this->get('/about-us')->assertOk()->getContent(), 'nowhere'))->toBe('')
            ->and(BlockPlacement::query()->count())->toBe(1);
    });

    it('keeps a block whose position the new theme lacks, and the page prints nothing for it', function () {
        drawnPage('About us');
        drawnBlock('text', 'Footer note');
        app(SiteSettings::class)->put(['theme' => 'full']);

        $this->get('/about-us')->assertOk()->assertSee('THEME full')->assertDontSee('Footer note');

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/about-us')->assertOk()->assertDontSee('Footer note');

        expect(BlockPlacement::query()->sole()->position)->toBe('footer');
    });

    it('draws a block in the visitor\'s language only, and the default language\'s with the fallback', function () {
        drawnPage('About us');
        drawnPage('Про нас', ['locale' => 'uk', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
        $plain = drawnBlock('text', 'English only');
        $withFallback = drawnBlock('text', 'English fallback', placement: ['fallback' => true]);
        Entry::factory()->published()->translationOf($withFallback, 'uk')->create(['title' => 'Чернетка', 'status' => 'draft', 'published_at' => null]);
        $translated = drawnBlock('text', 'Translated', placement: ['fallback' => true]);
        Entry::factory()->published()->translationOf($translated, 'uk')->create(['title' => 'Перекладено']);

        expect($plain)->toBeInstanceOf(Entry::class);

        $uk = positionHtml($this->get('/uk/pro-nas')->assertOk()->getContent(), 'footer');

        expect($uk)->not->toContain('English only')
            ->and($uk)->toContain('English fallback')
            ->and($uk)->not->toContain('Чернетка')
            ->and($uk)->toContain('Перекладено')
            ->and($uk)->not->toContain('Translated');
    });

    it('prints nothing at all for a block missing in the language, with no empty wrapper', function () {
        drawnPage('Про нас', ['locale' => 'uk', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
        drawnBlock('menu', 'Menu', ['fields' => ['items' => [['id' => 'a', 'label' => 'Home', 'link' => ['kind' => 'home'], 'children' => []]]]]);

        expect(positionHtml($this->get('/uk/pro-nas')->assertOk()->getContent(), 'footer'))->toBe('');
    });
});

describe('where a block shows', function () {
    beforeEach(function () {
        $this->about = drawnPage('About us');
        $this->team = Entry::factory()->published()->childOf($this->about)->create(['title' => 'Team', 'slug' => 'team']);
        $this->people = Entry::factory()->published()->childOf($this->team)->create(['title' => 'People', 'slug' => 'people']);
        $this->contact = drawnPage('Contact');
        $this->post = drawnPage('Hello', ['type' => 'posts']);
        $this->category = drawnPage('News', ['type' => 'categories']);
    });

    it('shows `only` blocks on the chosen pages, and under them with `children`', function () {
        drawnBlock('text', 'Only about', placement: ['visibility' => 'only', 'targets' => [['group' => $this->about->entry_group_id, 'children' => false]]]);
        drawnBlock('text', 'About tree', placement: ['visibility' => 'only', 'targets' => [['group' => $this->about->entry_group_id, 'children' => true]]]);

        $this->get('/about-us')->assertSee('THEME text: Only about')->assertSee('THEME text: About tree');
        $this->get('/about-us/team')->assertDontSee('Only about')->assertSee('THEME text: About tree');
        $this->get('/about-us/team/people')->assertDontSee('Only about')->assertSee('THEME text: About tree');
        $this->get('/contact')->assertDontSee('Only about')->assertDontSee('About tree');
    });

    it('hides `except` blocks on the chosen pages and shows them everywhere else', function () {
        drawnBlock('text', 'Not on team', placement: ['visibility' => 'except', 'targets' => [['group' => $this->team->entry_group_id, 'children' => true]]]);

        $this->get('/about-us')->assertSee('THEME text: Not on team');
        $this->get('/about-us/team')->assertDontSee('Not on team');
        $this->get('/about-us/team/people')->assertDontSee('Not on team');
        $this->get('/posts')->assertSee('THEME text: Not on team');
    });

    it('shows `types` blocks on the type\'s records, its list and the term pages of its taxonomies', function () {
        drawnBlock('text', 'For posts', placement: ['visibility' => 'types', 'targets' => ['posts']]);

        $this->get('/posts/hello')->assertOk()->assertSee('THEME text: For posts');
        $this->get('/posts')->assertOk()->assertSee('THEME blocks: list')->assertSee('THEME text: For posts');
        $this->get('/categories/news')->assertOk()->assertSee('THEME blocks: term')->assertSee('THEME text: For posts');
        $this->get('/about-us')->assertOk()->assertDontSee('For posts');
        $this->get('/')->assertOk()->assertDontSee('For posts');
    });

    it('shows `home` blocks on the home page whichever view draws it, and the home record\'s group there too', function () {
        $this->useHomeType();
        app(ContentTypes::class)->register(new TextBlock);
        drawnBlock('text', 'Home only', placement: ['visibility' => 'only', 'targets' => ['home']]);
        drawnBlock('text', 'Contact page', placement: ['visibility' => 'only', 'targets' => [['group' => $this->contact->entry_group_id, 'children' => false]]]);

        // the theme's home, without a home record
        $this->get('/')->assertOk()->assertSee('THEME blocks: home')->assertSee('THEME text: Home only')->assertDontSee('Contact page');
        $this->get('/about-us')->assertOk()->assertDontSee('Home only');

        // a home record, drawn by the theme's home; a block placed on the home record's group shows there too
        $home = homeRecord('en', ['title' => 'Welcome']);
        drawnBlock('text', 'Home group', placement: ['visibility' => 'only', 'targets' => [['group' => $home->entry_group_id, 'children' => false]]]);

        $this->get('/')->assertOk()->assertSee('THEME blocks: home')->assertSee('THEME text: Home only')->assertSee('THEME text: Home group')->assertDontSee('Contact page');
        $this->get('/about-us')->assertOk()->assertDontSee('Home only')->assertDontSee('Home group');
        expect(app(BlockContext::class)->isHome())->toBeFalse();

        $this->get('/');
        expect(app(BlockContext::class)->record()?->is($home))->toBeTrue();
    });

    it('shows `home` blocks on Hata\'s introduction, drawn under a theme without a home view', function () {
        $this->useHomeType();
        app(ContentTypes::class)->register(new TextBlock);
        useThemesFolder(['no-home' => "<?php\n\nreturn ['name' => 'No home', 'positions' => ['footer' => 'Footer']];\n"]);
        app(SiteSettings::class)->put(['theme' => 'no-home']);
        drawnBlock('text', 'Home only', placement: ['visibility' => 'only', 'targets' => ['home']]);

        // the introduction prints no positions: the blocks a theme layout would print there are asked for
        $this->get('/')->assertOk()->assertSee('data-test="hata-intro"', escape: false);

        expect(app(BlockContext::class)->isHome())->toBeTrue()
            ->and(array_map(fn (Entry $block): string => $block->title, app(Blocks::class)->in('footer')))->toBe(['Home only']);
    });

    it('shows only the blocks for every page on an error page', function () {
        drawnBlock('text', 'Everywhere');
        drawnBlock('text', 'Not on about', placement: ['visibility' => 'except', 'targets' => [['group' => $this->about->entry_group_id, 'children' => false]]]);

        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('THEME blocks: 404')
            ->assertSee('THEME text: Everywhere')
            ->assertDontSee('Not on about');
    });

    it('matches a preview as the record it previews', function () {
        $draft = drawnPage('Draft page', ['status' => 'draft', 'published_at' => null]);
        drawnBlock('text', 'On the draft', placement: ['visibility' => 'only', 'targets' => [['group' => $draft->entry_group_id, 'children' => false]]]);

        $this->actingAs(User::factory()->withRole('editor')->create())
            ->withCookie((string) config('session.cookie'), 'a-session')
            ->get('/draft-page')->assertOk()->assertSee('THEME text: On the draft');
    });

    it('shows the blocks for every page, and those for every page except some, where no page context is set', function () {
        drawnBlock('text', 'Everywhere');
        drawnBlock('text', 'Only about', placement: ['visibility' => 'only', 'targets' => [['group' => $this->about->entry_group_id, 'children' => false]]]);
        drawnBlock('text', 'Except about', placement: ['visibility' => 'except', 'targets' => [['group' => $this->about->entry_group_id, 'children' => false], 'home']]);
        drawnBlock('text', 'For posts', placement: ['visibility' => 'types', 'targets' => ['posts']]);

        app()->forgetScopedInstances();

        expect(array_map(fn (Entry $block): string => $block->title, app(Blocks::class)->in('footer')))->toBe(['Everywhere', 'Except about']);
    });
});

describe('menus', function () {
    it('links items to records, the home page, lists and addresses, in the visitor\'s language', function () {
        $about = drawnPage('About us');
        $aboutUk = Entry::factory()->published()->translationOf($about, 'uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
        $menu = [
            ['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []],
            ['id' => 'b', 'label' => null, 'link' => ['kind' => 'home'], 'children' => []],
            ['id' => 'c', 'label' => null, 'link' => ['kind' => 'list', 'type' => 'posts'], 'children' => []],
            ['id' => 'd', 'label' => 'Shop', 'link' => ['kind' => 'url', 'url' => 'https://shop.example.com/'], 'children' => []],
        ];
        $block = drawnBlock('menu', 'Main menu', ['fields' => ['items' => $menu]], ['fallback' => true]);

        $en = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($en)->toContain('<nav class="hata-block hata-block-menu"')
            ->and($en)->toContain('<a href="'.url('/').'/about-us" aria-current="page">About us</a>')
            ->and($en)->toContain('<a href="'.url('/').'">'.e(__('hata::blocks.public.home')).'</a>')
            ->and($en)->toContain('<a href="'.url('/').'/posts">Posts</a>')
            ->and($en)->toContain('<a href="https://shop.example.com/">Shop</a>');

        $uk = positionHtml($this->get('/uk/pro-nas')->assertOk()->getContent(), 'footer');

        expect($uk)->toContain('<a href="'.url('/').'/uk/pro-nas" aria-current="page">Про нас</a>')
            ->and($uk)->toContain('<a href="'.url('/').'/uk/posts">')
            ->and($block->id)->not->toBe($aboutUk->id);
    });

    it('leaves out an item whose record is not public in the language, with its children, for editors too', function () {
        $about = drawnPage('About us');
        Entry::factory()->published()->translationOf($about, 'uk')->create(['title' => 'Чернетка', 'slug' => 'chernetka', 'path' => 'chernetka', 'status' => 'draft', 'published_at' => null]);
        $contact = drawnPage('Contact');
        $contactUk = Entry::factory()->published()->translationOf($contact, 'uk')->create(['title' => 'Контакти', 'slug' => 'kontakty', 'path' => 'kontakty']);
        $menu = [
            ['id' => 'a', 'label' => 'About', 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => [
                ['id' => 'b', 'label' => 'Child of about', 'link' => ['kind' => 'entry', 'group' => $contact->entry_group_id], 'children' => []],
            ]],
            ['id' => 'c', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $contact->entry_group_id], 'children' => []],
        ];
        $block = drawnBlock('menu', 'Menu', ['fields' => ['items' => $menu]]);
        Entry::factory()->published()->translationOf($block, 'uk')->create(['fields' => ['items' => $menu]]);

        $this->actingAs(User::factory()->withRole('super-admin')->create())->withCookie((string) config('session.cookie'), 'a-session');
        $uk = positionHtml($this->get('/uk/kontakty')->assertOk()->getContent(), 'footer');

        expect($uk)->not->toContain('About')
            ->and($uk)->not->toContain('Чернетка')
            ->and($uk)->not->toContain('Child of about')
            ->and($uk)->toContain('<a href="'.url('/').'/uk/kontakty" aria-current="page">Контакти</a>')
            ->and($contactUk->locale)->toBe('uk');
    });

    it('leaves out a list item whose type is off or has no list, and an address that is not allowed', function () {
        drawnPage('About us');
        $menu = [
            ['id' => 'a', 'label' => 'Posts', 'link' => ['kind' => 'list', 'type' => 'posts'], 'children' => []],
            ['id' => 'b', 'label' => 'Pages', 'link' => ['kind' => 'list', 'type' => 'pages'], 'children' => []],
            ['id' => 'c', 'label' => 'Evil', 'link' => ['kind' => 'url', 'url' => 'javascript:alert(1)'], 'children' => []],
            ['id' => 'd', 'label' => 'Kept', 'link' => ['kind' => 'url', 'url' => '/kept'], 'children' => []],
        ];
        drawnBlock('menu', 'Menu', ['fields' => ['items' => $menu]]);
        app(SiteSettings::class)->put(['content_disabled_types' => ['posts']]);

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($html)->not->toContain('Posts')
            ->and($html)->not->toContain('Pages')
            ->and($html)->not->toContain('javascript')
            ->and($html)->toContain('<a href="/kept">Kept</a>');
    });

    it('escapes labels, nests children and marks the current item', function () {
        $about = drawnPage('About us');
        $team = Entry::factory()->published()->childOf($about)->create(['title' => 'Team <b>', 'slug' => 'team']);
        $menu = [
            ['id' => 'a', 'label' => '<script>alert(1)</script>', 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => [
                ['id' => 'b', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $team->entry_group_id], 'children' => []],
            ]],
        ];
        drawnBlock('menu', 'Menu "main"', ['fields' => ['items' => $menu]]);

        $html = positionHtml($this->get('/about-us/team')->assertOk()->getContent(), 'footer');

        expect($html)->not->toContain('<script>')
            ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->and($html)->toContain('aria-label="Menu &quot;main&quot;"')
            ->and($html)->toMatch('~<li class="hata-menu-item">\s*<a href="'.url('/').'/about-us">&lt;script&gt;~')
            ->and($html)->toMatch('~<ul class="hata-menu-children">\s*<li class="hata-menu-item is-current">\s*<a href="'.url('/').'/about-us/team" aria-current="page">Team &lt;b&gt;</a>~');
    });
});

describe('the default views', function () {
    it('draws a menu only as deep as the theme draws its position, and gives every block view the depth', function () {
        $path = storage_path('framework/testing/themes-'.bin2hex(random_bytes(4)));
        File::copyDirectory(dirname(__DIR__, 2).'/fixtures/themes/blocks', "{$path}/blocks");
        File::put("{$path}/blocks/theme.php", '<?php return ["name" => "Blocks", "positions" => ["header" => "Header", "sidebar" => "Sidebar", "footer" => ["label" => "Footer", "menuDepth" => 1]]];');
        config(['hata.themes.path' => $path]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($path));

        $about = drawnPage('About us');
        $menu = [['id' => 'a', 'label' => 'About', 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => [
            ['id' => 'b', 'label' => 'Deeper', 'link' => ['kind' => 'home'], 'children' => []],
        ]]];
        drawnBlock('menu', 'Menu', ['fields' => ['items' => $menu]]);
        $seen = [];
        View::composer('hata::blocks.menu', function ($view) use (&$seen): void {
            $seen[] = $view->getData()['menuDepth'] ?? 'missing';
        });

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($html)->toContain('>About</a>')
            ->and($html)->not->toContain('Deeper')
            ->and($html)->not->toContain('hata-menu-children')
            ->and($seen)->toBe([1]);

        // without a depth every level is drawn
        expect((string) view('hata::blocks.menu', ['block' => new Entry(['title' => 'Menu']), 'fields' => ['items' => [['label' => 'A', 'url' => '/a', 'current' => false, 'children' => [['label' => 'B', 'url' => '/b', 'current' => false, 'children' => []]]]]], 'body' => '', 'position' => 'aside', 'menuDepth' => null]))
            ->toContain('hata-menu-children')->toContain('>B</a>');
    });

    it('draws contacts with a tel: link per phone, a mailto: link and a map link', function () {
        drawnPage('About us');
        drawnBlock('contacts', 'Contacts', [
            'fields' => ['address' => "Main st. 1\n<Kyiv>", 'hours' => 'Mon–Fri'],
        ]);
        Entry::query()->where('type', 'contacts')->update(['shared' => json_encode([
            'phones' => "+38 (044) 123-45-67\n\n 0 800 500 <1>",
            'email' => 'hello@example.com',
            'map_url' => 'https://maps.example.com/?q=1&z=2',
        ])]);

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($html)->toContain('class="hata-block hata-block-contacts"')
            ->and($html)->toContain('<a href="tel:+380441234567">+38 (044) 123-45-67</a>')
            ->and($html)->toContain('<a href="tel:08005001">0 800 500 &lt;1&gt;</a>')
            ->and($html)->toContain('<a href="mailto:hello@example.com">hello@example.com</a>')
            ->and($html)->toContain('Main st. 1<br />')
            ->and($html)->toContain('&lt;Kyiv&gt;')
            ->and($html)->toContain('<a href="https://maps.example.com/?q=1&amp;z=2" rel="noopener">');
    });

    it('draws a slider as a list of slides with their images, texts and links', function () {
        drawnPage('About us');
        $image = Media::factory()->image(1200, 600)->create(['alt' => ['en' => 'Roof']]);
        $page = drawnPage('Offer');
        drawnBlock('slider', 'Slider', ['fields' => ['slides' => [
            ['image' => $image->id, 'title' => 'First <slide>', 'text' => 'Text', 'link' => ['kind' => 'entry', 'group' => $page->entry_group_id]],
            ['image' => 999999, 'title' => 'No image', 'text' => null, 'link' => null],
        ]]]);

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($html)->toContain('<ul class="hata-block-slides">')
            ->and($html)->toContain('src="'.e($image->url()).'"')
            ->and($html)->toContain('alt="Roof"')
            ->and($html)->toContain('First &lt;slide&gt;')
            ->and($html)->toContain('<a class="hata-block-slide-link" href="'.url('/').'/offer">Offer</a>')
            ->and(substr_count($html, '<img'))->toBe(1)
            ->and($html)->toContain('No image');
    });

    it('falls back to Hata\'s view when the theme\'s throws, and keeps the rest of the page', function () {
        Log::spy();
        drawnPage('About us');
        $image = Media::factory()->image(640, 480)->create();
        drawnBlock('text', 'Boom', ['body' => '<p>Body</p><img data-media-id="'.$image->id.'" alt="Pic">'], ['position' => 'header']);

        $html = $this->get('/about-us')->assertOk()->assertSee('<h1>About us</h1>', escape: false)->getContent();

        expect(positionHtml($html, 'header'))->toContain('<div class="hata-block hata-block-text">')
            ->and(positionHtml($html, 'header'))->toContain('src="'.e($image->url()).'"')
            ->and(positionHtml($html, 'header'))->not->toContain('THEME text');

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'theme::blocks.text'))->once();
    });

    it('prints nothing when Hata\'s view throws too, and keeps the rest of the page', function () {
        Log::spy();
        View::prependNamespace('hata', dirname(__DIR__, 2).'/fixtures/views/throwing-blocks');
        drawnPage('About us');
        drawnBlock('text', 'Boom', ['body' => '<p>Body</p>'], ['position' => 'header']);
        drawnBlock('banners', 'Banner', ['fields' => ['caption' => 'Hi']]);
        drawnBlock('text', 'Calm', ['body' => '<p>Calm</p>']);

        $html = $this->get('/about-us')->assertOk()->assertSee('<h1>About us</h1>', escape: false)->getContent();

        expect(positionHtml($html, 'header'))->toBe('')
            ->and(positionHtml($html, 'footer'))->toBe('<div class="theme-text">THEME text: Calm <p>Calm</p></div>');

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'theme::blocks.text'))->once();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Hata text view failed.'))->once();
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Hata banners view failed.'))->once();
    });

    it('draws the page without blocks when the blocks cannot be read', function () {
        Log::spy();
        drawnPage('About us');
        drawnBlock('text', 'Calm', ['body' => '<p>Calm</p>']);
        Schema::drop('block_placements');

        $html = $this->get('/about-us')->assertOk()->assertSee('<h1>About us</h1>', escape: false)->getContent();

        expect(positionHtml($html, 'header'))->toBe('')
            ->and(positionHtml($html, 'footer'))->toBe('');

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'The blocks could not be read'))->once();
    });

    it('prints nothing for a block type with no view, and logs it once', function () {
        Log::spy();
        drawnPage('About us');
        drawnBlock('banners', 'Banner', ['fields' => ['caption' => 'Hi']]);

        expect(positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer'))->toBe('');
        $this->get('/about-us')->assertOk();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'banners'))->once();
    });
});

describe('links of slides and fallbacks', function () {
    it('leaves out a slide\'s link to a record that is not public, and keeps the slide', function () {
        drawnPage('About us');
        $draft = drawnPage('Coming soon', ['status' => 'draft', 'published_at' => null]);
        $slider = drawnBlock('slider', 'Slider', ['fields' => ['slides' => [
            ['image' => null, 'title' => 'Soon', 'text' => null, 'link' => ['kind' => 'entry', 'group' => $draft->entry_group_id]],
        ]]]);

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect($html)->toContain('Soon')->not->toContain('hata-block-slide-link')->not->toContain('coming-soon')
            ->and(app(Blocks::class)->fields($slider)['slides'][0]['link'])->toBeNull();
    });

    it('resolves the links of a menu shown by the fallback in the visitor\'s language', function () {
        $about = drawnPage('About us');
        Entry::factory()->published()->translationOf($about, 'uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
        $contact = drawnPage('Contact');
        drawnBlock('menu', 'Menu', ['fields' => ['items' => [
            ['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []],
            ['id' => 'b', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $contact->entry_group_id], 'children' => []],
        ]]], ['fallback' => true]);

        $html = positionHtml($this->get('/uk/pro-nas')->assertOk()->getContent(), 'footer');

        expect($html)->toContain('<nav class="hata-block hata-block-menu" aria-label="Menu">')
            ->and($html)->toContain('href="'.url('/uk/pro-nas').'"')
            ->and($html)->toContain('Про нас')
            ->and($html)->not->toContain('About us')
            ->and($html)->not->toContain('Contact');
    });
});

describe('the variables contract', function () {
    it('hands a theme the placed records and their fields ready to print', function () {
        $about = drawnPage('About us');
        $image = Media::factory()->image()->create();
        $slider = drawnBlock('slider', 'Slider', ['fields' => ['slides' => [
            ['image' => $image->id, 'title' => 'One', 'text' => 'Text', 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id]],
            ['image' => null, 'title' => 'Two', 'text' => null, 'link' => ['kind' => 'url', 'url' => '/two']],
        ]]], ['position' => 'header']);

        $this->get('/about-us')->assertOk();

        $blocks = app(Blocks::class);
        $in = $blocks->in('header');
        $fields = $blocks->fields($in[0]);

        expect(array_map(fn (Entry $block): int => $block->id, $in))->toBe([$slider->id])
            ->and(blocks_in('header')[0]->id)->toBe($slider->id)
            ->and($fields['slides'][0]['image'])->toBeInstanceOf(Media::class)
            ->and($fields['slides'][0]['image']->id)->toBe($image->id)
            ->and($fields['slides'][0]['title'])->toBe('One')
            ->and($fields['slides'][0]['link'])->toBe(['url' => url('/about-us'), 'label' => 'About us', 'current' => true])
            ->and($fields['slides'][1]['image'])->toBeNull()
            ->and($fields['slides'][1]['link'])->toBe(['url' => '/two', 'label' => '/two', 'current' => false])
            ->and((string) blocks('sidebar'))->toBe('');
    });
});

describe('per request', function () {
    it('builds the fields of a block only when it is asked for, with the files and links of all loaded at once', function () {
        $about = drawnPage('About us');
        $image = Media::factory()->image()->create();
        $footer = drawnBlock('menu', 'Footer menu', ['fields' => ['items' => [['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []]]]]);
        $aside = drawnBlock('slider', 'Aside', ['fields' => ['slides' => [['image' => $image->id, 'title' => 'T', 'text' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id]]]]], ['position' => 'sidebar']);

        // the list page prints header and footer, never the sidebar
        $this->get('/posts')->assertOk()->assertSee('THEME blocks: list')->assertSee('About us');

        $prepared = (fn (): array => $this->prepared)->call(app(Blocks::class));
        $batched = (fn (): array => $this->batched)->call(app(Blocks::class));

        expect(array_keys($prepared))->toBe([$footer->id])
            ->and(array_keys($batched))->toEqualCanonicalizing([$footer->id, $aside->id]);
    });

    it('forgets the links built for another language', function () {
        $about = drawnPage('About us');
        Entry::factory()->published()->translationOf($about, 'uk')->create(['title' => 'Про нас', 'slug' => 'pro-nas', 'path' => 'pro-nas']);
        $menu = drawnBlock('menu', 'Menu', ['fields' => ['items' => [['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []]]]]);
        $ukMenu = Entry::factory()->published()->translationOf($menu, 'uk')->create(['title' => 'Меню', 'fields' => $menu->fields]);

        app()->forgetScopedInstances();
        $blocks = app(Blocks::class);

        app(ContentLocales::class)->setCurrent('en');
        expect($blocks->in('footer')[0]->id)->toBe($menu->id)
            ->and($blocks->fields($menu)['items'][0]['label'])->toBe('About us');

        app(ContentLocales::class)->setCurrent('uk');
        expect($blocks->in('footer')[0]->id)->toBe($ukMenu->id)
            ->and($blocks->fields($ukMenu)['items'][0]['label'])->toBe('Про нас')
            ->and($blocks->placement($menu))->toBeNull();
    });

    it('forgets the `current` flags built for another page', function () {
        $about = drawnPage('About us');
        $menu = drawnBlock('menu', 'Menu', ['fields' => ['items' => [['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []]]]]);

        app()->forgetScopedInstances();
        $blocks = app(Blocks::class);

        app(BlockContext::class)->forRecord($about);
        expect($blocks->fields($menu)['items'][0]['current'])->toBeTrue();

        app(BlockContext::class)->forError();
        expect($blocks->fields($menu)['items'][0]['current'])->toBeFalse();
    });

    it('prints nothing, not even a line break, for a menu whose items lead nowhere and a slider of empty slides', function () {
        drawnPage('About us');
        drawnBlock('menu', 'Menu', ['fields' => ['items' => [['id' => 'a', 'label' => 'Gone', 'link' => ['kind' => 'entry', 'group' => 999999], 'children' => []]]]]);
        drawnBlock('slider', 'Slider', ['fields' => ['slides' => [
            ['image' => null, 'title' => null, 'text' => null, 'link' => null],
            ['image' => 999999, 'title' => '', 'text' => null, 'link' => null],
        ]]]);

        $this->get('/about-us')->assertOk();

        expect((string) blocks('footer'))->toBe('');
    });

    it('skips an empty slide and keeps the others', function () {
        drawnPage('About us');
        drawnBlock('slider', 'Slider', ['fields' => ['slides' => [
            ['image' => null, 'title' => 'Kept', 'text' => null, 'link' => null],
            ['image' => null, 'title' => null, 'text' => null, 'link' => null],
        ]]]);

        $html = positionHtml($this->get('/about-us')->assertOk()->getContent(), 'footer');

        expect(substr_count($html, '<li class="hata-block-slide">'))->toBe(1)
            ->and($html)->toContain('Kept');
    });
});

describe('cost', function () {
    it('costs one query for the positions, and none for a theme that prints none or for no theme', function () {
        drawnPage('About us', ['body' => '<p>Text</p>']);

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/about-us')->assertOk();
        $none = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        app(SiteSettings::class)->put(['theme' => 'partial']);
        $this->get('/about-us')->assertOk()->assertSee('THEME partial');
        $quiet = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        app(SiteSettings::class)->put(['theme' => 'blocks']);
        $this->get('/about-us')->assertOk()->assertSee('THEME blocks');
        $empty = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        expect($quiet)->toBe($none)->and($empty)->toBe($none + 1);
    });

    it('costs at most two queries for blocks and a menu in two positions, whatever their number', function () {
        $about = drawnPage('About us');
        $pages = collect(range(1, 5))->map(fn (int $i): Entry => drawnPage("Page {$i}"));

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/about-us')->assertOk();
        $none = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        app(SiteSettings::class)->put(['theme' => 'blocks']);
        drawnBlock('text', 'Note', ['body' => '<p>Note</p>'], ['position' => 'header']);
        drawnBlock('text', 'Other', ['body' => '<p>Other</p>'], ['position' => 'header']);
        drawnBlock('contacts', 'Contacts', ['fields' => ['address' => 'Here']]);
        $items = $pages->map(fn (Entry $page): array => ['id' => 'p'.$page->id, 'label' => null, 'link' => ['kind' => 'entry', 'group' => $page->entry_group_id], 'children' => [
            ['id' => 'c'.$page->id, 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []],
        ]])->all();
        drawnBlock('menu', 'Menu', ['fields' => ['items' => $items]]);
        drawnBlock('menu', 'Second menu', ['fields' => ['items' => $items]], ['position' => 'header']);

        $this->get('/about-us')->assertOk()->assertSee('Page 5');
        $drawn = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        expect($drawn)->toBe($none + 2);
    });

    it('adds one query for the media of every drawn block, and one for the ancestors of a `children` rule', function () {
        $about = drawnPage('About us');
        $team = Entry::factory()->published()->childOf($about)->create(['title' => 'Team', 'slug' => 'team']);

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/about-us/team')->assertOk();
        $none = drawQueriesOf(fn () => $this->get('/about-us/team')->assertOk());

        app(SiteSettings::class)->put(['theme' => 'blocks']);
        $images = Media::factory()->image()->count(3)->create();
        drawnBlock('slider', 'Slider', ['fields' => ['slides' => $images->map(fn (Media $image): array => ['image' => $image->id, 'title' => 'T', 'text' => null, 'link' => null])->all()]]);
        drawnBlock('text', 'Pictures', ['body' => '<img data-media-id="'.$images[0]->id.'" alt="a"><img data-media-id="'.$images[1]->id.'" alt="b">'], ['position' => 'header']);

        $this->get('/about-us/team')->assertOk();
        expect(drawQueriesOf(fn () => $this->get('/about-us/team')->assertOk()))->toBe($none + 2);

        drawnBlock('text', 'Under about', placement: ['visibility' => 'only', 'targets' => [['group' => $about->entry_group_id, 'children' => true]]]);

        $this->get('/about-us/team')->assertOk()->assertSee('THEME text: Under about');
        expect(drawQueriesOf(fn () => $this->get('/about-us/team')->assertOk()))->toBe($none + 3);
    });

    it('costs a guest 404 drawn by the theme one query for its blocks, and at most three with a menu and an image', function () {
        $about = drawnPage('About us');

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/no-such-page')->assertNotFound();
        $none = drawQueriesOf(fn () => $this->get('/no-such-page')->assertNotFound());

        app(SiteSettings::class)->put(['theme' => 'blocks']);
        drawnBlock('text', 'Note', ['body' => '<p>Note</p>']);

        $this->get('/no-such-page')->assertNotFound()->assertSee('THEME blocks: 404')->assertSee('THEME text: Note');
        expect(drawQueriesOf(fn () => $this->get('/no-such-page')->assertNotFound()))->toBe($none + 1);

        $image = Media::factory()->image()->create();
        drawnBlock('text', 'Picture', ['body' => '<img data-media-id="'.$image->id.'" alt="a">'], ['position' => 'header']);
        drawnBlock('menu', 'Menu', ['fields' => ['items' => [['id' => 'a', 'label' => null, 'link' => ['kind' => 'entry', 'group' => $about->entry_group_id], 'children' => []]]]], ['position' => 'header']);

        $this->get('/no-such-page')->assertNotFound()->assertSee('About us')->assertSee(e($image->url()), escape: false);
        expect(drawQueriesOf(fn () => $this->get('/no-such-page')->assertNotFound()))->toBe($none + 3);
    });

    it('runs no query for blocks while no block type is on', function () {
        drawnPage('About us');
        drawnBlock('text', 'Note');

        app(SiteSettings::class)->put(['theme' => '']);
        $this->get('/about-us')->assertOk();
        $none = drawQueriesOf(fn () => $this->get('/about-us')->assertOk());

        app(SiteSettings::class)->put(['theme' => 'blocks', 'content_disabled_types' => ['text', 'contacts', 'slider', 'menu', 'banners']]);
        $this->get('/about-us')->assertOk();

        expect(drawQueriesOf(fn () => $this->get('/about-us')->assertOk()))->toBe($none);
    });
});

it('sets the context of the page drawn', function () {
    $about = drawnPage('About us');

    $this->get('/about-us')->assertOk();

    expect(app(BlockContext::class)->record()?->id)->toBe($about->id);
});
