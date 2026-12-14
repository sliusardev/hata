<?php

use App\Models\User;
use Hata\Forms\Components\Repeater;
use Hata\Resources\Resources;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Inquiry;
use Tests\Fixtures\Resources\InquiryResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    translationFormLanguages(['en' => true, 'uk' => true, 'de' => false]);
    app(Resources::class)->register(new ProductResource);
    app(Resources::class)->register(new ProductCategoryResource);
});

/**
 * Stores the site's content languages (code => active), English the default.
 *
 * @param  array<string, bool>  $languages
 */
function translationFormLanguages(array $languages): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code, bool $active): array => ['code' => $code, 'active' => $active], array_keys($languages), $languages),
        'content_default_locale' => 'en',
    ]);
}

/**
 * @param  list<string>  $actions
 */
function actingAsProductEditor(array $actions = ['view', 'create', 'edit'], string $key = 'products'): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "{$key}.{$action}", $actions)])->create();
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $more
 */
function formProduct(string $name, string $locale = 'en', ?string $group = null, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name) ?: Str::random(8), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

function formCategory(string $name, string $locale = 'en', ?string $group = null): ProductCategory
{
    /** @var ProductCategory */
    return ProductCategory::query()->create(['name' => $name, 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : [])]);
}

/**
 * @param  array<string, mixed>  $query
 */
function productCreateForm(array $query = [], string $resource = 'products'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.create', ['resource' => $resource]);
}

function productEditForm(Product $product, string $resource = 'products'): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => $resource, 'record' => $product->id]);
}

it('creates a record in the chosen language', function () {
    actingAsProductEditor();

    productCreateForm()
        ->assertSet('locale', 'en')
        ->assertSeeHtml('data-test="translations-card"')
        ->assertSeeHtml('data-test="record-locale"')
        ->set('locale', 'uk')
        ->set('data.name', 'Дриль')
        ->set('data.slug', 'dryl')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->sole()->locale)->toBe('uk');

    productCreateForm(['locale' => 'uk'])->assertSet('locale', 'uk');

    // The list's language filter is the default of a new record.
    session()->put('resources.products.locale', 'uk');
    productCreateForm()->assertSet('locale', 'uk');
});

it('opens an empty translation form from a record', function () {
    actingAsProductEditor();
    $source = formProduct('Drill', more: ['code' => 'D-1', 'summary' => 'Strong']);
    $source->specs()->create(['name' => 'Power', 'value' => '800 W', 'position' => 0]);

    productCreateForm(['from' => (string) $source->id, 'locale' => 'uk'])
        ->assertSet('locale', 'uk')
        ->assertSet('fromId', $source->id)
        ->assertSet('data.name', '')
        ->assertSet('data.code', 'D-1')
        ->assertSet('data.summary', '')
        ->assertSet('children.specs', [])
        ->assertSeeHtml('data-test="translation-callout"')
        ->assertSee('A new translation of “Drill” (EN)')
        ->assertDontSeeHtml('data-test="record-locale"')
        ->set('data.name', 'Дриль')
        ->set('data.slug', 'dryl')
        ->call('save')
        ->assertHasNoErrors();

    $translation = Product::query()->where('locale', 'uk')->sole();

    expect($translation->translation_group)->toBe($source->translation_group)
        ->and($translation->code)->toBe('D-1')
        ->and($translation->specs()->count())->toBe(0);
});

it('disables the shared fields of a new translation for a user who may not edit its source, as content does', function () {
    $source = formProduct('Drill', more: ['code' => 'D-1']);
    $fields = fn (Testable $page): array => collect(['code', 'name'])
        ->mapWithKeys(fn (string $name): array => [$name => $page->instance()->fieldReadOnly($page->instance()->form->field($name))])
        ->all();

    actingAsProductEditor(['view', 'create']);
    $creator = productCreateForm(['from' => (string) $source->id, 'locale' => 'uk'])
        ->assertSeeHtml('data-test="shared-locked"')
        ->assertSee(__('hata::resources.form.translation.shared_locked'));

    expect($fields($creator))->toBe(['code' => true, 'name' => false]);

    actingAsProductEditor();
    $editor = productCreateForm(['from' => (string) $source->id, 'locale' => 'uk'])
        ->assertDontSeeHtml('data-test="shared-locked"');

    expect($fields($editor))->toBe(['code' => false, 'name' => false]);

    // A record of its own (no source) is never locked, whatever the user may do.
    actingAsProductEditor(['view', 'create']);
    productCreateForm()->assertDontSeeHtml('data-test="shared-locked"');
});

it('opens a copy with copy=1', function () {
    actingAsProductEditor();
    $source = formProduct('Drill', more: ['code' => 'D-1', 'summary' => 'Strong']);
    $spec = $source->specs()->create(['name' => 'Power', 'value' => '800 W', 'position' => 0]);

    productCreateForm(['from' => (string) $source->id, 'locale' => 'uk', 'copy' => '1'])
        ->assertSet('copy', true)
        ->assertSet('data.name', 'Drill')
        ->assertSet('data.slug', '')
        ->assertSet('data.summary', 'Strong')
        ->assertSet('children.specs', [['id' => null, 'name' => 'Power', 'value' => '800 W']])
        ->assertSee('A copy of “Drill” (EN)')
        ->set('data.slug', 'drill')
        ->call('save')
        ->assertHasNoErrors();

    $translation = Product::query()->where('locale', 'uk')->sole();

    expect($translation->specs()->sole()->only(['name', 'value']))->toBe(['name' => 'Power', 'value' => '800 W'])
        ->and($translation->specs()->sole()->id)->not->toBe($spec->id)
        ->and($source->specs()->sole()->id)->toBe($spec->id);
});

it('maps the category to its translation', function () {
    actingAsProductEditor();
    $tools = formCategory('Tools');
    $instruments = formCategory('Інструменти', 'uk', $tools->translation_group);
    $garden = formCategory('Garden');
    $drill = formProduct('Drill', more: ['category_id' => $tools->id]);
    $rake = formProduct('Rake', more: ['category_id' => $garden->id]);

    productCreateForm(['from' => (string) $drill->id, 'locale' => 'uk'])
        ->assertSet('data.category_id', (string) $instruments->id)
        ->assertSee('Інструменти')
        ->assertDontSee('Garden');

    productCreateForm(['from' => (string) $rake->id, 'locale' => 'uk'])->assertSet('data.category_id', '');
});

it('redirects to the existing translation', function () {
    actingAsProductEditor();
    $source = formProduct('Drill');
    $translation = formProduct('Дриль', 'uk', $source->translation_group);

    productCreateForm(['from' => (string) $source->id, 'locale' => 'uk'])
        ->assertRedirect(route('admin.resources.edit', ['resource' => 'products', 'record' => $translation->id]));

    productCreateForm(['from' => (string) $source->id, 'locale' => 'en'])
        ->assertRedirect(route('admin.resources.edit', ['resource' => 'products', 'record' => $source->id]));
});

it('404s for a source outside the resource\'s query', function () {
    actingAsProductEditor();
    $trashed = formProduct('Old');
    $trashed->delete();

    productCreateForm(['from' => (string) $trashed->id, 'locale' => 'uk'])->assertNotFound();
    productCreateForm(['from' => '999', 'locale' => 'uk'])->assertNotFound();
    productCreateForm(['from' => 'x', 'locale' => 'uk'])->assertNotFound();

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
    actingAsProductEditor(key: 'visible-products');
    $hidden = formProduct('Hidden');

    productCreateForm(['from' => (string) $hidden->id, 'locale' => 'uk'], 'visible-products')->assertNotFound();
});

it('links an existing record after showing the shared differences', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill', more: ['code' => 'D-1']);
    $alone = formProduct('Дриль', 'uk', more: ['code' => 'OLD']);
    $same = formProduct('Пила', 'uk', more: ['code' => 'D-1']);
    $taken = formProduct('Saw');
    formProduct('Пилка', 'uk', $taken->translation_group);

    productEditForm($drill)
        ->assertSeeHtml('data-test="translation-choose-uk"')
        ->assertSeeHtml('wire:key="resource-translation-picker"');

    $picker = Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $drill->id])
        ->call('choose', 'uk')
        ->assertSet('open', true)
        ->assertSeeHtml('data-test="link-candidate-'.$alone->id.'"')
        ->assertSeeHtml('data-test="link-candidate-'.$same->id.'"')
        ->assertSee('Пилка')
        ->set('search', 'дри')
        ->assertSeeHtml('data-test="link-candidate-'.$alone->id.'"')
        ->assertDontSeeHtml('data-test="link-candidate-'.$same->id.'"')
        ->call('pick', $alone->id)
        ->assertSet('confirmingId', $alone->id)
        ->assertSeeHtml('data-test="link-differences"')
        ->assertSee('OLD')
        ->assertNotDispatched('translations-changed');

    expect($alone->fresh()->translation_group)->not->toBe($drill->translation_group);

    $picker->call('pick', $alone->id)->assertDispatched('translations-changed')->assertSet('open', false);

    expect($alone->fresh()->translation_group)->toBe($drill->translation_group)
        ->and($alone->fresh()->code)->toBe('D-1');

    // A record with nothing to change is linked at the first click.
    $saw = formProduct('Jigsaw', more: ['code' => 'D-1']);
    Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $saw->id])
        ->call('choose', 'uk')
        ->call('pick', $same->id)
        ->assertDispatched('translations-changed');

    expect($same->fresh()->translation_group)->toBe($saw->translation_group);
});

it('cannot link a record outside the resource\'s query', function () {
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
    actingAsProductEditor(key: 'visible-products');
    $drill = formProduct('Drill');
    $hidden = formProduct('Hidden', 'uk');

    Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'visible-products', 'recordId' => $drill->id])
        ->call('choose', 'uk')
        ->assertDontSeeHtml('data-test="link-candidate-'.$hidden->id.'"')
        ->call('pick', $hidden->id)
        ->assertNotFound();

    expect($hidden->fresh()->translation_group)->not->toBe($drill->translation_group);
});

it('never hands the browser a translation\'s record through the unlink check', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');
    $dryl = formProduct('Дриль', 'uk', $drill->translation_group);

    expect(fn () => productEditForm($drill)->call('unlinkTarget', $dryl->id))
        ->toThrow(MethodNotFoundException::class);
});

it('unlinks', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');
    $dryl = formProduct('Дриль', 'uk', $drill->translation_group);
    $other = formProduct('Saw');

    productEditForm($drill)
        ->assertSeeHtml('data-test="translation-unlink-uk"')
        ->call('confirmUnlink', $dryl->id)
        ->assertSet('showUnlinkModal', true)
        ->assertSee('“Дриль” will stop being a translation.')
        ->call('unlink')
        ->assertSet('showUnlinkModal', false)
        ->assertSeeHtml('data-test="translation-create-uk"');

    expect($dryl->fresh()->translation_group)->not->toBe($drill->translation_group);

    productEditForm($drill)->call('confirmUnlink', $other->id)->assertNotFound();

    // Without the right to edit there is nothing to unlink.
    actingAsProductEditor(['view']);
    $saw = formProduct('Jigsaw');
    formProduct('Лобзик', 'uk', $saw->translation_group);

    productEditForm($saw)
        ->assertDontSeeHtml('data-test="translation-unlink-uk"')
        ->assertDontSeeHtml('data-test="unlink-translation"')
        ->call('confirmUnlink', $saw->id)
        ->assertNotFound();
});

it('hides the language card on a one-language site', function () {
    translationFormLanguages(['en' => true]);
    actingAsProductEditor();
    $drill = formProduct('Drill');

    productEditForm($drill)
        ->assertDontSeeHtml('data-test="translations-card"')
        ->assertDontSeeHtml('data-test="header-translations"')
        ->assertDontSeeHtml('resource-translation-picker');

    productCreateForm(['locale' => 'uk'])
        ->assertOk()
        ->assertDontSeeHtml('data-test="translations-card"')
        ->set('data.name', 'Saw')
        ->set('data.slug', 'saw')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->where('name', 'Saw')->sole()->locale)->toBe('en');
});

it('adds a related record in the parent\'s language', function () {
    app(Resources::class)->register(new class extends ProductCategoryResource
    {
        public function key(): string
        {
            return 'listed-categories';
        }

        public function form(): array
        {
            return [...parent::form(), Repeater::make('products')->relationship()->asList()];
        }
    });
    $user = User::factory()->withPermissions(['admin.access', 'listed-categories.view', 'listed-categories.edit', 'products.view', 'products.create'])->create();
    $this->actingAs($user);
    $tools = formCategory('Tools');
    $instruments = formCategory('Інструменти', 'uk', $tools->translation_group);

    $add = route('admin.resources.create', ['resource' => 'products', 'category_id' => $instruments->id, 'locale' => 'uk']);

    Livewire::test('hata::admin.resources.edit', ['resource' => 'listed-categories', 'record' => $instruments->id])
        ->assertSeeHtml('href="'.e($add).'"');

    productCreateForm(['category_id' => (string) $instruments->id, 'locale' => 'uk'])
        ->assertSet('locale', 'uk')
        ->assertSet('data.category_id', (string) $instruments->id);

    // A category of another language is not this product's to take.
    productCreateForm(['category_id' => (string) $instruments->id, 'locale' => 'en'])->assertSet('data.category_id', '');
});

it('offers only active languages for a new record or translation, and keeps a record in a switched-off language editable', function () {
    actingAsProductEditor();

    productCreateForm()
        ->assertSeeHtml('data-test="locale-choice-uk"')
        ->assertDontSeeHtml('data-test="locale-choice-de"')
        ->set('locale', 'de')
        ->assertSet('locale', 'en');

    productCreateForm(['locale' => 'de'])->assertNotFound();
    productCreateForm(['locale' => 'fr'])->assertNotFound();

    $drill = formProduct('Drill');
    productEditForm($drill)
        ->assertSeeHtml('data-test="translation-create-uk"')
        ->assertDontSeeHtml('data-test="translation-create-de"')
        ->assertDontSeeHtml('data-test="translation-choose-de"');
    productCreateForm(['from' => (string) $drill->id, 'locale' => 'de'])->assertNotFound();

    $bohrer = formProduct('Bohrer', 'de');
    // a saved record in a switched-off language may move to a switched-on one its group lacks
    productEditForm($bohrer)
        ->assertOk()
        ->assertSeeHtml('data-test="record-locale-move"')
        ->assertSeeHtml('data-test="locale-move-en"')
        ->set('data.name', 'Bohrmaschine')
        ->call('save')
        ->assertHasNoErrors();

    expect($bohrer->fresh()->name)->toBe('Bohrmaschine');
});

it('marks a stored related record that is in the trash', function () {
    app(Resources::class)->register(new InquiryResource);
    $user = User::factory()->withPermissions(['admin.access', 'inquiries.view', 'inquiries.edit'])->create();
    $this->actingAs($user);
    $drill = formProduct('Drill');
    formProduct('Saw');
    $inquiry = Inquiry::query()->create(['name' => 'Ask', 'product_id' => $drill->id]);
    $drill->delete();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'inquiries', 'record' => $inquiry->id])
        ->assertSee('Drill (EN) (in the trash)')
        ->assertSee('Saw (EN)')
        ->set('data.message', 'Still interested')
        ->call('save')
        ->assertHasNoErrors();

    expect($inquiry->fresh()->product_id)->toBe($drill->id);
});

it('links only a candidate of the open dialog', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');
    $bohrer = formProduct('Bohrer', 'de');
    $saw = formProduct('Saw');
    $pilka = formProduct('Пилка', 'uk', $saw->translation_group);
    $alone = formProduct('Дриль', 'uk');

    $picker = fn () => Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $drill->id]);

    // Not opened through choose(): nothing to link.
    $picker()->call('pick', $alone->id)->assertNotFound();

    // A record in another or a switched-off language is not a candidate.
    $picker()->call('choose', 'uk')->call('pick', $bohrer->id)->assertNotFound();
    $picker()->call('choose', 'de')->assertNotFound();

    expect($bohrer->fresh()->translation_group)->not->toBe($drill->translation_group)
        ->and($pilka->fresh()->translation_group)->toBe($saw->translation_group)
        ->and($alone->fresh()->translation_group)->not->toBe($drill->translation_group);
});

it('lists the language\'s newest records first, linked ones too, in two queries', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');
    $undated = formProduct('Нова без дати', 'uk');
    Product::query()->whereKey($undated->id)->toBase()->update(['created_at' => null]);
    $old = formProduct('Нова стара', 'uk', more: ['created_at' => now()->subDays(3)]);
    $newest = formProduct('Нова найновіша', 'uk', more: ['created_at' => now()->subDay()]);
    $middle = formProduct('Нова середня', 'uk', more: ['created_at' => now()->subDays(2)]);
    $order = array_map(fn (Product $product): string => 'data-test="link-candidate-'.$product->id.'"', [$newest, $middle, $old, $undated]);
    $saw = formProduct('Saw');
    $linked = formProduct('Пилка', 'uk', $saw->translation_group, ['created_at' => now()]);

    $picker = Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $drill->id])
        ->call('choose', 'uk')
        ->assertSeeHtmlInOrder(['data-test="link-candidate-'.$linked->id.'"', ...$order])
        ->assertSeeHtml('data-test="link-candidate-linked"')
        ->assertSeeHtml('data-test="link-candidate-date"');

    // A search keeps the order (a record without a date last, on every database).
    $picker->set('search', 'нова')->assertSeeHtmlInOrder($order);

    // While open, a render reads the resource's table twice, the list and its records' other languages, whatever the
    // number of rows; once when nothing is found.
    $productQueries = function (Testable $picker): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $picker->set('search', '');
        $count = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'fixture_products'))->count();
        DB::disableQueryLog();

        return $count;
    };
    $picker->set('search', 'x');
    expect($productQueries($picker))->toBe(2);
    foreach (range(1, 6) as $i) {
        formProduct("Ще {$i}", 'uk');
    }
    $picker->set('search', 'x');

    expect($productQueries($picker))->toBe(2)
        ->and($newest->fresh()->translation_group)->not->toBe($drill->translation_group);
});

it('runs no query against the resource\'s table while the picker is closed', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');
    formProduct('Дриль', 'uk');

    DB::flushQueryLog();
    DB::enableQueryLog();
    Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $drill->id])
        ->assertSet('open', false)
        ->set('search', 'дри')
        ->assertDontSeeHtml('data-test="link-candidate-');
    $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'fixture_products'));
    DB::disableQueryLog();

    expect($queries)->toBeEmpty();
});

it('says when the language has no record, and offers a record linked elsewhere, which leaves its group after a confirm', function () {
    actingAsProductEditor();
    translationFormLanguages(['en' => true, 'uk' => true, 'pl' => true]);
    $drill = formProduct('Drill');
    $picker = fn () => Livewire::test('hata::resource-translation-picker', ['resourceKey' => 'products', 'recordId' => $drill->id]);

    $picker()->call('choose', 'uk')
        ->assertSeeHtml('data-test="link-empty"')
        ->assertSee('There are no Українська records yet.');

    $saw = formProduct('Saw');
    $linked = formProduct('Пилка', 'uk', $saw->translation_group);
    $polish = formProduct('Piła', 'pl', $saw->translation_group);

    $picker()->call('choose', 'uk')
        ->assertSeeHtml('data-test="link-candidate-'.$linked->id.'"')
        ->assertSee(__('hata::resources.translations.linked_to', ['languages' => 'EN, PL']))
        ->call('pick', $linked->id)
        ->assertSeeHtml('data-test="link-leaves"')
        ->assertSet('confirmingId', $linked->id)
        ->call('pick', $linked->id)
        ->assertDispatched('translations-changed');

    expect($linked->fresh()->translation_group)->toBe($drill->translation_group)
        ->and($polish->fresh()->translation_group)->toBe($saw->translation_group)
        ->and($saw->fresh()->translation_group)->toBe($saw->translation_group);

    $picker()->call('choose', 'pl')->set('search', 'zzz')->assertSee('Nothing found.');
});

it('refuses a language change on a translation\'s form, and moves a saved record only when it is saved', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');

    productCreateForm(['from' => (string) $drill->id, 'locale' => 'uk'])->set('locale', 'en')->assertForbidden();
    productEditForm($drill)->set('locale', 'uk')->assertOk()->assertSet('locale', 'uk');

    expect($drill->fresh()->locale)->toBe('en');
});

it('words the language card as content does', function () {
    actingAsProductEditor();
    translationFormLanguages(['en' => true, 'uk' => true, 'pl' => true]);
    $drill = formProduct('Drill');
    formProduct('Дриль', 'uk', $drill->translation_group);
    app()->setLocale('uk');

    productEditForm($drill)
        // The card's title is content's, the unlink button and its dialog say the same word, and the copy reads in Ukrainian.
        ->assertSee(__('hata::content.form.language.title'))
        ->assertSee('Мова і переклади')
        ->assertSeeHtml('aria-label="Відв’язати"')
        ->assertSee('Відв’язати від перекладів?')
        ->assertSee('Копія з версії «English»')
        ->assertDontSee('Від’єднати');
});

it('draws a new translation\'s own language in the header as a dashed "+" until it is saved, as content does', function () {
    actingAsProductEditor();
    $drill = formProduct('Drill');

    $html = productCreateForm(['from' => (string) $drill->id, 'locale' => 'uk'])
        ->assertSeeHtml('data-test="header-translations"')
        ->html();

    $header = Str::between($html, 'data-test="header-translations"', 'data-test="translation-callout"');

    expect($header)->toContain('data-test="chip-uk" data-state="missing"')
        ->and($header)->toContain('>+uk</a>')
        ->and($header)->not->toContain('data-state="this"')
        ->and($header)->toContain('data-test="chip-en"');
});

it('says why a relationship to a translatable model offers nothing in the record\'s language', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.create', 'product-categories.view', 'product-categories.create'])->create());
    formCategory('Tools');

    // English has a category: no hint.
    productCreateForm(['locale' => 'en'])->assertDontSeeHtml('data-test="belongs-to-empty-category_id"');

    productCreateForm(['locale' => 'uk'])
        ->assertSeeHtml('data-test="belongs-to-empty-category_id"')
        ->assertSee('No Product categories in Українська yet.')
        ->assertSeeHtml('href="'.e(route('admin.resources.create', ['resource' => 'product-categories', 'locale' => 'uk'])).'"');
});
