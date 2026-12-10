<?php

use App\Models\User;
use Hata\Actions\Settings\RemoveContentLocale;
use Hata\Exceptions\ContentLocaleException;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use Tests\Fixtures\Resources\InquiryResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true], ['code' => 'de', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    app(Resources::class)->register(new ProductCategoryResource);
    app(Resources::class)->register(new ProductResource);
    app(Resources::class)->register(new InquiryResource);
});

it('refuses to remove a language a translatable resource still uses', function () {
    $admin = User::factory()->withPermissions(['admin.access', 'settings.edit'])->create();
    Product::query()->create(['name' => 'Дриль', 'slug' => 'dryl', 'locale' => 'uk'])->delete();
    Product::query()->create(['name' => 'Пила', 'slug' => 'pyla', 'locale' => 'uk']);

    expect(fn () => app(RemoveContentLocale::class)->handle($admin, 'uk'))
        ->toThrow(ContentLocaleException::class, trans_choice('hata::site_settings.languages.errors.resource_has_records', 2, ['label' => (new ProductResource)->pluralModelLabel()]));

    ProductCategory::query()->create(['name' => 'Werkzeug', 'locale' => 'de']);

    expect(fn () => app(RemoveContentLocale::class)->handle($admin, 'de'))->toThrow(ContentLocaleException::class);

    Product::withTrashed()->where('locale', 'uk')->forceDelete();
    app(RemoveContentLocale::class)->handle($admin, 'uk');

    expect(app(ContentLocales::class)->codes())->toBe(['en', 'de']);
});
