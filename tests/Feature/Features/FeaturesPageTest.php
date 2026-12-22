<?php

use App\Models\User;
use Hata\Actions\Settings\SwitchFeature;
use Hata\Exceptions\ProtectedActionException;
use Hata\Features\Feature;
use Hata\Features\Features;
use Hata\Hata;
use Hata\Livewire\Admin\FeaturesPage;
use Hata\Notifications\Notification;
use Hata\Pages\SubNavigationPosition;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    // the test's own features alone, whatever Hata declares
    app()->instance(Features::class, (new Features)->category('site', 'hata::features.categories.site', 10));
});

function declareFeatures(): void
{
    Hata::features()
        ->category('shop', 'The shop', order: 20)
        ->add(Feature::make('banner')->label('Sale banner')->description('The strip over every page.'))
        ->add(Feature::make('cart')->label('Shopping cart')->category('shop'))
        ->add(Feature::make('wishlist')->label('Wish list')->category('shop')->default(false));
}

function featuresUser(string ...$permissions): User
{
    return User::factory()->withPermissions(['admin.access', ...$permissions])->create();
}

test('a card per category lists its features with their state', function () {
    declareFeatures();

    $this->actingAs(featuresUser('features.view', 'features.edit'))
        ->get(route('admin.pages.features'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="feature-group-site"', 'Sale banner', 'The strip over every page.', 'data-test="feature-group-shop"', 'The shop', 'Shopping cart', 'Wish list'], false)
        ->assertSeeInOrder(['data-test="feature-cart"', 'data-active="true"', 'data-test="feature-wishlist"', 'data-active="false"'], false);
});

test('the tabs show with several categories, the search with more than ten features', function () {
    $this->actingAs(featuresUser('features.view'));
    Hata::features()->add(Feature::make('banner'));

    Livewire::test(FeaturesPage::class)->assertDontSeeHtml('data-test="feature-categorys"')->assertDontSeeHtml('data-test="feature-search"');

    declareFeatures();
    Livewire::test(FeaturesPage::class)->assertSeeHtml('data-test="feature-category-shop"')->assertDontSeeHtml('data-test="feature-search"');

    foreach (range(1, 8) as $number) {
        Hata::features()->add(Feature::make("part-{$number}"));
    }

    Livewire::test(FeaturesPage::class)->assertSeeHtml('data-test="feature-search"');
});

test('a feature is switched on at once, and off after a confirmation', function () {
    declareFeatures();
    $this->actingAs(featuresUser('features.view', 'features.edit'));

    Livewire::test(FeaturesPage::class)->call('toggle', 'wishlist', true)->assertRedirect(route('admin.pages.features'));
    expect(Hata::features()->active('wishlist'))->toBeTrue();
    Notification::assertNotified(__('hata::features.messages.turned_on', ['feature' => 'Wish list']));

    $page = Livewire::test(FeaturesPage::class, ['category' => 'shop'])
        ->set('category', 'shop')
        ->call('toggle', 'cart', false)
        ->assertSet('showOffModal', true)
        ->assertNoRedirect();
    expect(Hata::features()->active('cart'))->toBeTrue();

    $page->call('turnOff')->assertRedirect(route('admin.pages.features', ['category' => 'shop']));
    expect(Hata::features()->active('cart'))->toBeFalse();
});

test('a click on a page that is out of date never does the opposite', function () {
    declareFeatures();
    $this->actingAs(featuresUser('features.view', 'features.edit'));
    $page = Livewire::test(FeaturesPage::class);
    Hata::features()->switch(['cart' => false]);

    // the page still shows it on, and the click means off
    $page->call('toggle', 'cart', false)->assertSet('showOffModal', false)->assertRedirect(route('admin.pages.features'));

    expect(Hata::features()->active('cart'))->toBeFalse();
});

test('the categories are tabs above, or a list at the side when the site says so', function () {
    declareFeatures();
    $this->actingAs(featuresUser('features.view'));

    Livewire::test(FeaturesPage::class)
        ->assertDontSeeHtml('data-tabs-vertical')
        ->assertSeeHtml('data-test="feature-category-shop"')
        ->assertSeeHtml('max-w-3xl');

    Hata::features()->subNavigationPosition(SubNavigationPosition::Start);

    Livewire::test(FeaturesPage::class)
        ->assertSeeHtml('data-tabs-vertical')
        ->assertSeeHtml('data-test="feature-category-shop"')
        ->assertSeeHtml('max-w-5xl');
});

test('a tab that is gone shows every category', function () {
    declareFeatures();
    $this->actingAs(featuresUser('features.view'));

    Livewire::withQueryParams(['category' => 'gone'])->test(FeaturesPage::class)->assertSet('category', '');
    Livewire::withQueryParams(['category' => 'shop'])->test(FeaturesPage::class)->assertSet('category', 'shop');
});

test('without features.edit the switches are disabled and the server refuses', function () {
    declareFeatures();
    $this->actingAs(featuresUser('features.view'));

    Livewire::test(FeaturesPage::class)
        ->assertDontSeeHtml('data-test="feature-switch-wishlist"')
        ->call('toggle', 'wishlist', true)
        ->assertForbidden();

    expect(Hata::features()->active('wishlist'))->toBeFalse()
        ->and(fn () => app(SwitchFeature::class)->handle(featuresUser('settings.edit'), 'cart', false))->toThrow(AuthorizationException::class);
});

test('a feature without a switch is refused', function () {
    declareFeatures();
    Hata::features()->remove('cart');

    app(SwitchFeature::class)->handle(featuresUser('features.edit'), 'cart', false);
})->throws(ProtectedActionException::class);

test('the page needs features.view', function () {
    declareFeatures();

    $this->actingAs(featuresUser('settings.edit'))->get(route('admin.pages.features'))->assertForbidden();
});

test('the menu item is there once a feature is declared', function () {
    $this->actingAs(featuresUser('features.view'));

    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('/admin/features');

    declareFeatures();
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('/admin/features');
});

test('hata:admin lists the features', function () {
    declareFeatures();

    $this->artisan('hata:admin')->expectsOutputToContain('off, off by default, in category [shop]')->assertSuccessful();
});
