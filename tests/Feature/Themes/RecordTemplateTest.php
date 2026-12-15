<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Fixtures\BrandsType;
use Tests\Fixtures\Content\PromoHomeType;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    seedRolesAndPermissions();
    app(ContentTypes::class)->register(new ProductsType)->register(new BrandsType);
});

function themeForTemplates(string $key): void
{
    app(SiteSettings::class)->put(['theme' => $key]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function templatedRecord(string $type, string $title, array $attributes = []): Entry
{
    $slug = Str::slug($title);

    return Entry::factory()->published()->create(['type' => $type, 'title' => $title, 'slug' => $slug, 'path' => $slug, ...$attributes]);
}

function templateEditor(): User
{
    return User::factory()->withPermissions(['admin.access', 'pages.view', 'pages.edit', 'pages.create', 'products.view', 'products.edit', 'products.create', 'brands.view', 'brands.edit', 'brands.create'])->create();
}

describe('rendering', function () {
    beforeEach(fn () => themeForTemplates('full'));

    it('draws a record with its template, before the type template', function () {
        templatedRecord('pages', 'Promo', ['template' => 'landing']);

        $this->get('/promo')->assertOk()
            ->assertSee('THEME full: templates/landing')
            ->assertDontSee('THEME full: types/pages/entry')
            ->assertSee('<h1>Promo</h1>', escape: false);
    });

    it('draws the home record with its type\'s template, then the editor\'s, before the theme home, from its home/ folder', function () {
        $this->useHomeType(PromoHomeType::class);
        app(SiteSettings::class)->put([
            'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
            'content_default_locale' => 'en',
        ]);
        homeRecord('en', ['title' => 'Welcome']);
        homeRecord('uk', ['title' => 'Вітаємо', 'template' => 'winter-sale']);

        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('THEME full: home/')->assertSee('<h1>Welcome</h1>', escape: false);

        // the code's template (uk: `promo`) beats the editor's (`winter-sale`), which beats the theme home
        $this->get('/uk')->assertOk()->assertSee('THEME full: home/promo')->assertDontSee('THEME full: home/winter-sale')->assertSee('<h1>Вітаємо</h1>', escape: false);

        Entry::query()->ofType('home')->where('locale', 'en')->update(['template' => 'winter-sale']);

        $this->get('/')->assertOk()->assertSee('THEME full: home/winter-sale')->assertSee('<h1>Welcome</h1>', escape: false);

        // the general templates/ folder is not the home's, even for a key the manifest offers every type
        Entry::query()->ofType('home')->where('locale', 'en')->update(['template' => 'wide']);

        $this->get('/')->assertOk()->assertSee('THEME full: home')->assertDontSee('THEME full: templates/wide');
    });

    it('draws a term with its template', function () {
        templatedRecord('brands', 'Acme', ['template' => 'wide']);

        $this->get('/brands/acme')->assertOk()->assertSee('THEME full: templates/wide')->assertDontSee('THEME full: terms/brands');
    });

    it('skips a template the theme does not offer for the type', function () {
        templatedRecord('products', 'Mug', ['template' => 'landing', 'fields' => ['price' => 5]]);

        $this->get('/products/mug')->assertOk()->assertSee('THEME full: entry')->assertDontSee('templates/landing');
    });

    it('skips a stored value that is not a key', function () {
        templatedRecord('pages', 'Odd', ['template' => '../entry']);

        $this->get('/odd')->assertOk()->assertSee('THEME full: types/pages/entry');
    });
});

describe('the form', function () {
    beforeEach(function () {
        themeForTemplates('full');
        $this->actingAs(templateEditor());
    });

    it('offers the theme\'s templates for the type', function () {
        $page = templatedRecord('pages', 'About');
        $product = templatedRecord('products', 'Mug', ['fields' => ['price' => 5]]);

        $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))->assertOk()
            ->assertSee('data-test="field-template"', escape: false)
            ->assertSee('Landing page')
            ->assertSee('Wide');

        // a type registered by the test is not in the admin routes' pattern, which is built as the routes load
        Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $product->id])
            ->assertSeeHtml('data-test="field-template"')
            ->assertDontSee('Landing page')
            ->assertSee('Wide');
    });

    it('stores a template the theme offers and refuses one it does not', function () {
        $page = templatedRecord('pages', 'About');

        Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
            ->set('data.template', 'nope')
            ->call('save')
            ->assertHasErrors('data.template');

        expect($page->fresh()->template)->toBeNull();

        Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
            ->set('data.template', 'wide')
            ->call('save')
            ->assertHasNoErrors();

        expect($page->fresh()->template)->toBe('wide');

        Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
            ->assertSet('data.template', 'wide')
            ->set('data.template', '')
            ->call('save')
            ->assertHasNoErrors();

        expect($page->fresh()->template)->toBeNull();
    });

    it('refuses a template offered only for another type', function () {
        $product = templatedRecord('products', 'Mug', ['fields' => ['price' => 5]]);

        Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $product->id])
            ->set('data.template', 'landing')
            ->call('save')
            ->assertHasErrors('data.template');
    });

    it('creates a record with a template', function () {
        Livewire::withQueryParams(['locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'pages'])
            ->set('data.title', 'Promo')
            ->set('address.slug', 'promo')
            ->set('data.template', 'landing')
            ->call('save')
            ->assertHasNoErrors();

        expect(Entry::query()->where('path', 'promo')->value('template'))->toBe('landing');
    });
});

describe('a template the theme in use lacks', function () {
    beforeEach(function () {
        themeForTemplates('partial');
        $this->actingAs(templateEditor());
    });

    it('is shown as an extra option, saved back unchanged and skipped at render', function () {
        $page = templatedRecord('pages', 'Promo', ['template' => 'landing']);

        $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))->assertOk()
            ->assertSee('data-test="field-template"', escape: false)
            ->assertSee(__('hata::content.form.template_missing', ['key' => 'landing']));

        Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
            ->assertSet('data.template', 'landing')
            ->set('data.title', 'Promo page')
            ->call('save')
            ->assertHasNoErrors();

        expect($page->fresh()->template)->toBe('landing');

        $this->get('/promo')->assertOk()->assertSee('THEME partial: entry');
    });

    it('cannot be swapped for another key the theme lacks', function () {
        $page = templatedRecord('pages', 'Promo', ['template' => 'landing']);

        Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
            ->set('data.template', 'wide')
            ->call('save')
            ->assertHasErrors('data.template');

        expect($page->fresh()->template)->toBe('landing');
    });
});

it('is carried by a translation copy', function () {
    $page = templatedRecord('pages', 'Promo', ['template' => 'landing']);

    expect($page->copyFor('uk')['template'])->toBe('landing');
});

it('keeps a translation\'s template when the theme in use lacks it', function () {
    app(SiteSettings::class)->put(['content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]], 'content_default_locale' => 'en']);
    themeForTemplates('partial');
    $this->actingAs(templateEditor());
    $page = templatedRecord('pages', 'Promo', ['template' => 'landing', 'locale' => 'en']);

    Livewire::withQueryParams(['locale' => 'uk', 'from' => (string) $page->id])->test('hata::admin.resources.create', ['resource' => 'pages'])
        ->assertSet('data.template', 'landing')
        ->set('data.title', 'Промо')
        ->set('address.slug', 'promo-uk')
        ->call('save')
        ->assertHasNoErrors();

    expect(Entry::query()->where('locale', 'uk')->value('template'))->toBe('landing');
});

it('draws no template select without a theme and without a stored value', function () {
    $this->actingAs(templateEditor());
    $page = templatedRecord('pages', 'About');

    $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))->assertOk()
        ->assertDontSee('data-test="field-template"', escape: false);
});

it('reads the templates from the manifest in the admin, never running the theme\'s code', function () {
    useThemesFolder(['coded' => <<<'PHP'
        <?php

        return [
            'name' => 'Coded',
            'class' => 'Themes\Coded\Theme',
            'templates' => ['landing' => ['label' => 'Coded landing']],
        ];
        PHP]);
    $folder = config('hata.themes.path').'/coded';
    File::put("{$folder}/functions.php", "<?php\n\napp()->instance('themes.coded.functions', true);\n");
    File::ensureDirectoryExists("{$folder}/src");
    File::put("{$folder}/src/Theme.php", "<?php\n\nnamespace Themes\\Coded;\n\nclass Theme extends \\Hata\\Themes\\Theme\n{\n    public function boot(): void\n    {\n        app()->instance('themes.coded.boots', true);\n    }\n}\n");
    themeForTemplates('coded');
    $this->actingAs(templateEditor());
    $page = templatedRecord('pages', 'About');

    $this->get(route('admin.content.edit', ['resource' => 'pages', 'record' => $page->id]))->assertOk()->assertSee('Coded landing');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
        ->set('data.template', 'nope')
        ->call('save')
        ->assertHasErrors('data.template');

    Livewire::test('hata::admin.resources.edit', ['resource' => 'pages', 'record' => $page->id])
        ->set('data.template', 'landing')
        ->call('save')
        ->assertHasNoErrors();

    expect($page->fresh()->template)->toBe('landing')
        ->and(app()->bound('themes.coded.boots'))->toBeFalse()
        ->and(app()->bound('themes.coded.functions'))->toBeFalse();
});
