<?php

use App\Models\User;
use Hata\Content\BlockType;
use Hata\Content\Types\PagesType;
use Hata\Models\Entry;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;
use Tests\Fixtures\Content\BannersBlockType;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    app(ContentTypes::class)->register(new BannersBlockType);
    seedRolesAndPermissions();
});

it('registers a block type in the content registry, with the permissions of a content type', function () {
    $types = app(ContentTypes::class);
    $banners = $types->get('banners');

    expect($banners)->toBeInstanceOf(BlockType::class)
        ->and($banners->routable())->toBeFalse()
        ->and($banners->hierarchical())->toBeFalse()
        ->and($banners->base('en'))->toBeNull()
        ->and($types->get('pages')->routable())->toBeTrue()
        ->and(app(PermissionRegistry::class)->groups()['banners'])->toBe(['banners.view', 'banners.create', 'banners.edit', 'banners.delete']);
});

it('has no SEO or image part, and keeps the status and the body', function () {
    $banners = app(ContentTypes::class)->get('banners');

    expect($banners->supports('seo'))->toBeFalse()
        ->and($banners->supports('image'))->toBeFalse()
        ->and($banners->supports('publication'))->toBeTrue()
        ->and($banners->supports('body'))->toBeTrue();
});

it('lets a block type opt in to the image, never to SEO', function () {
    $type = new class extends BannersBlockType
    {
        protected function without(): array
        {
            return [];
        }
    };

    expect($type->supports('image'))->toBeTrue()
        ->and($type->supports('seo'))->toBeFalse();
});

it('lists the active block types apart from the routable ones', function () {
    $types = app(ContentTypes::class);

    expect(array_map(fn ($type) => $type->key(), $types->blocks()))->toBe(['banners'])
        ->and(array_map(fn ($type) => $type->key(), $types->routable()))->toBe([PagesType::KEY]);

    app(SiteSettings::class)->put(['content_disabled_types' => ['banners']]);

    expect($types->blocks())->toBe([])
        ->and($types->isActive('banners'))->toBeFalse();
});

it('never answers a public address with a block record', function () {
    Entry::factory()->published()->create(['type' => 'banners', 'title' => 'Summer sale', 'slug' => 'summer', 'path' => 'summer']);

    $this->get('/summer')->assertNotFound();
    $this->actingAs(User::factory()->withRole('super-admin')->create())->get('/summer')->assertNotFound();
});

it('leaves block records out of the sitemap', function () {
    Entry::factory()->published()->create(['type' => 'banners', 'title' => 'Summer sale', 'slug' => 'summer', 'path' => 'summer']);
    Entry::factory()->published()->create(['type' => 'pages', 'title' => 'About', 'slug' => 'about', 'path' => 'about']);

    $xml = $this->get('/sitemap.xml')->assertOk()->streamedContent();

    expect($xml)->toContain('/about</loc>')
        ->not->toContain('/summer</loc>');
});

it('leaves block types out of the content dashboard widget', function () {
    Entry::factory()->published()->create(['type' => 'banners', 'title' => 'Summer sale', 'slug' => 'summer', 'path' => 'summer']);
    $this->actingAs(User::factory()->withRole('super-admin')->create());

    Livewire::test('hata::admin.widgets.content')
        ->assertSee('Pages')
        ->assertDontSee('Banners');
});

it('never makes a block type an item of the menu: its records are on the Blocks page', function () {
    $user = User::factory()->withRole('super-admin')->create();

    $items = collect(app(AdminMenu::class)->for($user)['content']['items'])->keyBy('key');

    expect($items->keys()->all())->toContain('content.pages', 'blocks')
        ->not->toContain('content.banners')
        ->and(app(ContentTypes::class)->get('banners')->adminListUrl())->toBe(route('admin.blocks.all.index', ['filter' => ['type' => 'banners']]));
});

it('reserves no slug for a block: its slug is an internal name, never an address', function () {
    app(ContentTypes::class)->register(new ProductsType);
    $paths = app(ResourcePaths::class);
    $block = Entry::factory()->create(['type' => 'banners', 'title' => 'Login', 'slug' => '']);

    expect($paths->publicResourceOf($block))->toBeNull()
        ->and($block->path)->toBe('login')
        ->and(Entry::factory()->create(['type' => 'banners', 'title' => 'Products', 'slug' => ''])->path)->toBe('products')
        ->and($paths->isReserved(app(ContentTypes::class)->get('pages'), 'en', null, 'login'))->toBeTrue();
});

it('leaves block records out of hata:content-check', function () {
    app(ContentTypes::class)->register(new ProductsType);
    Entry::factory()->create(['type' => 'banners', 'title' => 'Products', 'slug' => 'products', 'path' => 'products']);

    $this->artisan('hata:content-check')->assertSuccessful();
});

it('shows the content dashboard widget only to a user who may list a routable type', function () {
    $blocksOnly = User::factory()->withPermissions(['admin.access', 'banners.view'])->create();
    $editor = User::factory()->withPermissions(['admin.access', 'banners.view', 'pages.view'])->create();

    $keys = fn (User $user): array => array_map(fn ($widget): string => $widget->key, app(DashboardWidgets::class)->for($user));

    expect($keys($blocksOnly))->toBe(['recent-changes'])
        ->and($keys($editor))->toBe(['content', 'recent-changes']);
});
