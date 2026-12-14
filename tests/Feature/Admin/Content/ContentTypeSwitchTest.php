<?php

use App\Models\User;
use Hata\Actions\Settings\SetContentTypeActive;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Exceptions\ProtectedActionException;
use Hata\Livewire\Admin\Settings\ContentTypesSettingsPage;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Toast;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    app(ContentTypes::class)->register(new ProductsType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
});

function typesAdmin(): User
{
    return User::factory()->withRole('admin')->create();
}

test('a type is switched off and on again, and its records stay', function () {
    $types = app(ContentTypes::class);
    $product = Entry::factory()->published()->create(['type' => 'products', 'slug' => 'chair', 'path' => 'chair']);

    expect($types->isActive('products'))->toBeTrue()->and(array_keys($types->active()))->toBe(['pages', 'products']);

    app(SetContentTypeActive::class)->handle(typesAdmin(), 'products', false);

    expect($types->isActive('products'))->toBeFalse()
        ->and(array_keys($types->active()))->toBe(['pages'])
        ->and(array_keys($types->all()))->toBe(['pages', 'products'])
        ->and(Entry::find($product->id))->not->toBeNull();

    app(SetContentTypeActive::class)->handle(typesAdmin(), 'products', true);

    expect($types->isActive('products'))->toBeTrue()->and($types->disabledKeys())->toBe([]);
});

test('the pages type, an unknown type and an actor without settings.edit are refused', function () {
    $switch = app(SetContentTypeActive::class);

    expect(fn () => $switch->handle(typesAdmin(), 'pages', false))->toThrow(ProtectedActionException::class)
        ->and(fn () => $switch->handle(typesAdmin(), 'recipes', false))->toThrow(ProtectedActionException::class)
        ->and(fn () => $switch->handle(User::factory()->withRole('editor')->create(), 'products', false))->toThrow(AuthorizationException::class)
        ->and(app(ContentTypes::class)->isActive('pages'))->toBeTrue()
        ->and(app(ContentTypes::class)->isActive('products'))->toBeTrue();
});

test('a type that is off has no admin pages, no menu item and no public address', function () {
    $this->actingAs($admin = typesAdmin());
    $product = Entry::factory()->published()->create(['type' => 'products', 'slug' => 'chair', 'path' => 'chair']);

    $this->get('/products/chair')->assertOk();
    $this->get(route('admin.dashboard'))->assertSee('Products');

    app(SetContentTypeActive::class)->handle($admin, 'products', false);

    $this->get('/products/chair')->assertNotFound();
    $this->get(route('admin.dashboard'))->assertDontSee('Products');
    Livewire::test('hata::admin.resources.index', ['resource' => 'products'])->assertNotFound();
    Livewire::test('hata::admin.resources.create', ['resource' => 'products'])->assertNotFound();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $product->id])->assertNotFound();
    Livewire::test('hata::admin.resources.index', ['resource' => 'pages'])->assertOk();
});

test('a switched-off type is closed everywhere: its addresses, an open form\'s next update, and its links still build', function () {
    $this->actingAs($admin = typesAdmin());
    $product = Entry::factory()->published()->create(['type' => 'products', 'title' => 'Chair', 'slug' => 'chair', 'path' => 'chair']);
    $type = app(ContentTypes::class)->get('products');
    $open = Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $product->id])->assertOk();

    app(SetContentTypeActive::class)->handle($admin, 'products', false);

    $this->get(route('admin.dashboard'))->assertDontSee($type->getUrl(), false);
    $this->get($type->getUrl())->assertNotFound();
    $this->get($type->getUrl('create'))->assertNotFound();
    $this->get($type->getUrl('edit', ['record' => $product->id]))->assertNotFound();
    $open->set('data.title', 'Stool')->assertNotFound();

    expect($type->getUrl('edit', ['record' => $product->id]))->toBe(route('admin.content.edit', ['resource' => 'products', 'record' => $product->id]))
        ->and($product->fresh()->title)->toBe('Chair');
});

test('the base of a type that is off stays reserved, and the media library still names its records without a link', function () {
    $this->actingAs($admin = typesAdmin());
    $file = Media::factory()->create();
    $product = Entry::factory()->create(['type' => 'products', 'title' => 'Chair', 'image_id' => $file->id]);
    MediaUsage::sync($product, 'image_id', [$file->id]);

    app(SetContentTypeActive::class)->handle($admin, 'products', false);

    Livewire::withQueryParams(['locale' => 'en'])
        ->test('hata::admin.resources.create', ['resource' => 'pages'])
        ->set('data.title', 'Products')
        ->set('address.slug', 'products')
        ->call('save')
        ->assertHasErrors('address.slug');

    expect($product->mediaUsageLabel('image_id'))->toContain('Chair')
        ->and($product->mediaUsageUrl('image_id', $admin))->toBeNull();
});

test('the settings tab lists the types and switches them, asking before switching one off', function () {
    $this->actingAs(typesAdmin());
    Entry::factory()->count(2)->create(['type' => 'products']);

    $page = Livewire::test(ContentTypesSettingsPage::class)
        ->assertSeeHtml('data-test="content-type-pages" data-active="true"')
        ->assertSeeHtml('data-test="content-type-products" data-active="true"')
        ->assertDontSeeHtml('data-test="content-type-switch-pages"')
        ->assertDontSeeHtml('data-test="save-page"')
        ->assertSee(trans_choice('hata::site_settings.content.records', 2))
        ->call('toggleContentType', 'products')
        ->assertSet('showContentTypeModal', true);

    expect(app(ContentTypes::class)->isActive('products'))->toBeTrue();

    $page->call('turnOffContentType')->assertRedirect(route('admin.pages.content-types-settings'));

    expect(app(ContentTypes::class)->isActive('products'))->toBeFalse()
        ->and(session(Toast::SESSION_KEY)['text'])->toBe(__('hata::site_settings.content.messages.turned_off', ['type' => 'Products']));

    Livewire::test(ContentTypesSettingsPage::class)
        ->assertSeeHtml('data-test="content-type-products" data-active="false"')
        ->call('toggleContentType', 'products')
        ->assertSet('showContentTypeModal', false)
        ->assertRedirect(route('admin.pages.content-types-settings'));

    expect(app(ContentTypes::class)->isActive('products'))->toBeTrue();
});

test('switching a type needs settings.edit on the page too', function () {
    $this->actingAs(typesAdmin());
    $page = Livewire::test(ContentTypesSettingsPage::class);

    $this->actingAs(User::factory()->withRole('editor')->create());

    $page->call('toggleContentType', 'products')->assertForbidden();
});

test('the section lists the block types apart from the content types, and no block list without any', function () {
    $this->actingAs(typesAdmin());

    Livewire::test(ContentTypesSettingsPage::class)
        ->assertSeeHtml('data-test="content-types"')
        ->assertDontSeeHtml('data-test="block-types"');

    app(ContentTypes::class)->register(new TextBlock);

    Livewire::test(ContentTypesSettingsPage::class)
        ->assertSeeHtmlInOrder(['data-test="content-types"', 'data-test="content-type-products"', 'data-test="block-types"', 'data-test="content-type-text"'])
        ->assertSee(__('hata::site_settings.content.blocks_heading'));
});
