<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\OfficeResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductResource;
use Tests\Fixtures\Resources\ShelfCategoryResource;
use Tests\TestCase;

/**
 * A translatable parent (categories) and child (products), both booted with routes.
 */
function withShelves(TestCase $case, Closure $test): void
{
    // written before the second application boots: it shares this test's connection, inside its transaction
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]],
        'content_default_locale' => 'en',
    ]);
    $user = User::factory()->withPermissions(['admin.access', 'shelf-categories.view', 'shelf-categories.edit', 'products.view', 'products.create', 'products.edit'])->create();

    withBootConfig($case, ['hata.resources' => [MakerResource::class, MachineResource::class, OfficeResource::class, ProductResource::class, ShelfCategoryResource::class]], function () use ($test, $user): void {
        test()->actingAs($user);
        // the second application's connection shares the test's open transaction: its saves nest as savepoints
        (fn () => $this->transactions = 1)->call(DB::connection());

        $test();
    });
}

it('makes a product added to a category in the category\'s language, the language fixed and a forged one ignored', function () {
    withShelves($this, function (): void {
        /** @var ProductCategory $tools */
        $tools = ProductCategory::query()->create(['name' => 'Tools', 'locale' => 'en']);
        /** @var ProductCategory $instruments */
        $instruments = ProductCategory::query()->create(['name' => 'Інструменти', 'locale' => 'uk', 'translation_group' => $tools->translation_group]);
        $return = "/admin/resources/shelf-categories/{$instruments->id}/edit?relation=products";

        Livewire::withQueryParams(['return' => $return, 'locale' => 'en'])
            ->test('hata::admin.resources.create', ['resource' => 'products'])
            ->assertSet('returnTo', $return)
            ->assertSet('locale', 'uk')
            ->assertDontSeeHtml('data-test="record-locale"')
            ->assertSeeHtml('data-test="record-language"')
            ->set('locale', 'en')
            ->assertSet('locale', 'uk')
            ->set('data.name', 'Дриль')
            ->set('data.slug', 'dryl-'.Str::random(4))
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::query()->where('name', 'Дриль')->sole();

        expect($product->locale)->toBe('uk')
            ->and($product->category_id)->toBe($instruments->id);
    });
});

it('keeps a new translation in the language it was opened for, the tie\'s language aside', function () {
    withShelves($this, function (): void {
        /** @var ProductCategory $instruments */
        $instruments = ProductCategory::query()->create(['name' => 'Інструменти', 'locale' => 'uk']);
        /** @var Product $drill */
        $drill = Product::query()->create(['name' => 'Дриль', 'slug' => 'dryl', 'search_index' => 'дриль', 'locale' => 'uk', 'category_id' => $instruments->id]);
        $return = "/admin/resources/shelf-categories/{$instruments->id}/edit?relation=products";

        Livewire::withQueryParams(['return' => $return, 'from' => (string) $drill->id, 'locale' => 'en'])
            ->test('hata::admin.resources.create', ['resource' => 'products'])
            ->assertSet('locale', 'en');
    });
});
