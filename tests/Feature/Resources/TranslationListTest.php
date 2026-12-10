<?php

use App\Models\User;
use Hata\Enums\EntryStatus;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Hata\Testing\AssertsListQueries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

uses(AssertsListQueries::class);

/**
 * A product model with a tenant-like global scope of its own: what it hides is not shown, nor linked, by the chips.
 */
class ScopedListProduct extends Product
{
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn (Builder $query) => $query->where('name', '!=', 'Hidden'));
    }
}

beforeEach(function () {
    seedRolesAndPermissions();
    translationListLanguages(['en' => true, 'uk' => true, 'de' => false]);
    app(Resources::class)->register(new ProductResource);
});

/**
 * @param  array<string, bool>  $languages
 */
function translationListLanguages(array $languages): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code, bool $active): array => ['code' => $code, 'active' => $active], array_keys($languages), $languages),
        'content_default_locale' => 'en',
    ]);
}

/**
 * @param  list<string>  $actions
 */
function actingAsProductLister(array $actions = ['view', 'create', 'edit'], string $key = 'products'): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$key}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function listedProduct(string $name, string $locale = 'en', ?string $group = null, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

/**
 * @param  array<string, mixed>  $query
 */
function productList(array $query = [], string $resource = 'products'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource]);
}

it('shows chips without a query per row', function () {
    actingAsProductLister();
    $drill = listedProduct('Drill');
    $dryl = listedProduct('Дриль', 'uk', $drill->translation_group, ['status' => EntryStatus::Published, 'published_at' => now()->subDay()]);

    productList()
        ->assertSeeHtml('data-test="translations-'.$drill->id.'"')
        ->assertSeeHtml('data-test="chip-en" data-state="this"')
        ->assertSeeHtml('data-state="published"')
        ->assertSeeHtml('href="'.e(route('admin.resources.edit', ['resource' => 'products', 'record' => $dryl->id])).'"')
        // The title, not the chips, is the row's first link.
        ->assertSeeHtml('<a href="'.e(route('admin.resources.edit', ['resource' => 'products', 'record' => $drill->id])).'" wire:navigate class="font-medium');

    // The chips sit under the title, in the title's own cell, as the content list draws them: no column of their own.
    $html = productList()->html();
    expect($html)->toMatch('~<a href="'.preg_quote(e(route('admin.resources.edit', ['resource' => 'products', 'record' => $drill->id])), '~').'" wire:navigate class="font-medium[^"]*">(?:(?!</td>).)*Drill(?:(?!</td>).)*</a>(?:(?!</td>).)*data-test="translations-'.$drill->id.'"~s')
        ->and($html)->not->toContain('>Languages<');

    $this->assertListQueriesStable(
        function (int $count): void {
            for ($index = 0; $index < $count; $index++) {
                $product = listedProduct('Saw '.Str::random(6));
                listedProduct('Пила '.Str::random(6), 'uk', $product->translation_group);
            }
        },
        fn () => productList()->html(),
    );
});

it('filters by language', function () {
    actingAsProductLister();
    $drill = listedProduct('Drill');
    $dryl = listedProduct('Дриль', 'uk', $drill->translation_group);
    $bohrer = listedProduct('Bohrer', 'de');

    productList()
        ->assertSeeHtml('data-test="list-filter-locale"')
        ->assertSee('All languages')
        ->assertSee('Deutsch · off')
        ->assertSee('Drill')
        ->assertSee('Дриль')
        ->assertSee('Bohrer');

    productList(['filter' => ['locale' => 'uk']])
        ->assertDontSeeHtml('data-test="list-row-'.$drill->id.'"')
        ->assertSeeHtml('data-test="list-row-'.$dryl->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$bohrer->id.'"');

    expect(session('resources.products.locale'))->toBe('uk');

    productList()->set('filters.locale', 'de')
        ->assertSeeHtml('data-test="list-row-'.$bohrer->id.'"')
        ->assertDontSeeHtml('data-test="list-row-'.$drill->id.'"');

    expect(session('resources.products.locale'))->toBe('de');

    productList(['filter' => ['locale' => 'fr']])->assertSeeHtml('data-test="list-row-'.$drill->id.'"');

    expect(session('resources.products.locale'))->toBe('');
});

it('links a missing chip to the empty form', function () {
    actingAsProductLister();
    $drill = listedProduct('Drill');

    $empty = route('admin.resources.create', ['resource' => 'products', 'from' => $drill->id, 'locale' => 'uk']);

    productList()
        ->assertSeeHtml('href="'.e($empty).'"')
        ->assertDontSeeHtml('copy=1')
        // A switched-off language is not offered.
        ->assertDontSeeHtml('locale=de');

    // Without the right to create, a missing language is a plain code.
    actingAsProductLister(['view']);
    productList()->assertDontSeeHtml('href="'.e($empty).'"')->assertSeeHtml('data-test="chip-uk" data-state="missing"');
});

it('shows a translation the resource hides as taken, without a link', function () {
    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'visible-products';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('name', '!=', 'Hidden');
        }
    });
    actingAsProductLister(key: 'visible-products');
    $drill = listedProduct('Drill');
    $hidden = listedProduct('Hidden', 'uk', $drill->translation_group);
    $trashed = listedProduct('Bohrer', 'de', $drill->translation_group);
    $trashed->delete();

    $hiddenUrl = route('admin.resources.edit', ['resource' => 'visible-products', 'record' => $hidden->id]);

    productList(resource: 'visible-products')
        ->assertDontSeeHtml('href="'.e($hiddenUrl).'"')
        ->assertDontSee('Hidden')
        ->assertSeeHtml('data-test="chip-uk" data-state="draft"')
        ->assertSeeHtml('data-test="chip-de" data-state="trashed"')
        ->assertDontSeeHtml('locale=uk')
        ->assertDontSeeHtml('locale=de');
});

it('shows nothing of translations for a one-language site', function () {
    translationListLanguages(['en' => true]);
    actingAsProductLister();
    listedProduct('Drill');

    productList()
        ->assertSee('Drill')
        ->assertDontSeeHtml('data-test="translation-chips"')
        ->assertDontSeeHtml('data-test="list-filter-locale"')
        ->assertDontSee('Languages');
});

it('shows a translation a global scope of the model hides as taken, without a link', function () {
    app(Resources::class)->register(new class extends ProductResource
    {
        public static string $model = ScopedListProduct::class;

        public function key(): string
        {
            return 'scoped-products';
        }
    });
    actingAsProductLister(key: 'scoped-products');
    $drill = listedProduct('Drill');
    $hidden = listedProduct('Hidden', 'uk', $drill->translation_group);

    productList(resource: 'scoped-products')
        ->assertSee('Drill')
        ->assertDontSeeHtml('href="'.e(route('admin.resources.edit', ['resource' => 'scoped-products', 'record' => $hidden->id])).'"')
        ->assertSeeHtml('data-test="chip-uk" data-state="draft"')
        ->assertDontSeeHtml('locale=uk');
});
