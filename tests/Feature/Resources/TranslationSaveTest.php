<?php

use App\Models\User;
use Hata\Actions\Resources\SaveRecord;
use Hata\Exceptions\FormCardFailed;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\TextInput;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Resources\NewTranslation;
use Hata\Resources\Resource;
use Hata\Resources\ResourceForm;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\Inquiry;
use Tests\Fixtures\Resources\InquiryResource;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductResource;

beforeEach(function () {
    seedRolesAndPermissions();
    translationSaveLanguages(['en' => true, 'uk' => true, 'de' => false]);
});

/**
 * Stores the site's content languages (code => active), English the default.
 *
 * @param  array<string, bool>  $languages
 */
function translationSaveLanguages(array $languages): void
{
    app(SiteSettings::class)->put([
        'content_locales' => array_map(fn (string $code, bool $active): array => ['code' => $code, 'active' => $active], array_keys($languages), $languages),
        'content_default_locale' => 'en',
    ]);
}

/**
 * @param  list<string>  $actions
 */
function productUser(array $actions = ['view', 'create', 'edit']): User
{
    return User::factory()->withPermissions(['admin.access', ...array_map(fn (string $action): string => "products.{$action}", $actions)])->create();
}

/**
 * @param  array<string, mixed>  $data
 */
function saveProduct(array $data, ?Model $record = null, ?NewTranslation $translation = null, ?User $actor = null, ?Resource $resource = null, ?Closure $alsoSave = null): Product
{
    /** @var Product */
    return app(SaveRecord::class)->handle($actor ?? productUser(), $resource ?? new ProductResource, $record, $data, $alsoSave, [], $translation);
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, array<int, string>>
 */
function productSaveErrors(array $data, ?Model $record = null, ?NewTranslation $translation = null, ?Resource $resource = null): array
{
    try {
        saveProduct($data, $record, $translation, resource: $resource);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

function storedProduct(string $name, string $locale = 'en', ?string $group = null, array $more = []): Product
{
    /** @var Product */
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name), 'search_index' => mb_strtolower($name), 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : []), ...$more]);
}

function storedCategory(string $name, string $locale = 'en', ?string $group = null): ProductCategory
{
    /** @var ProductCategory */
    return ProductCategory::query()->create(['name' => $name, 'locale' => $locale, ...($group !== null ? ['translation_group' => $group] : [])]);
}

it('saves a new record in the default language', function () {
    $product = saveProduct(['name' => 'Drill', 'slug' => 'drill']);

    expect($product->locale)->toBe('en')
        ->and($product->translation_group)->toHaveLength(26);
});

it('saves a translation into the source\'s group', function () {
    $source = storedProduct('Drill');

    $translation = saveProduct(['name' => 'Дриль', 'slug' => 'dryl'], null, new NewTranslation('uk', $source));

    expect($translation->locale)->toBe('uk')
        ->and($translation->translation_group)->toBe($source->translation_group);

    $other = saveProduct(['name' => 'Saw', 'slug' => 'saw'], null, new NewTranslation('uk'));

    expect($other->translation_group)->not->toBe($source->translation_group);
});

it('refuses a source outside the resource\'s query', function () {
    $source = storedProduct('Drill');
    $source->delete();

    expect(fn () => saveProduct(['name' => 'Дриль', 'slug' => 'dryl'], null, new NewTranslation('uk', $source)))
        ->toThrow(AuthorizationException::class);

    $resource = new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function getEloquentQuery(): Builder
        {
            return parent::getEloquentQuery()->where('name', '!=', 'Hidden');
        }
    };
    $hidden = storedProduct('Hidden');

    expect(fn () => saveProduct(['name' => 'Дриль', 'slug' => 'dryl'], null, new NewTranslation('uk', $hidden), resource: $resource))
        ->toThrow(AuthorizationException::class)
        ->and(Product::withTrashed()->where('locale', 'uk')->exists())->toBeFalse();
});

it('refuses a language the group already has', function () {
    $source = storedProduct('Drill');
    $taken = storedProduct('Дриль', 'uk', $source->translation_group);

    expect(productSaveErrors(['name' => 'Дриль 2', 'slug' => 'dryl-2'], null, new NewTranslation('uk', $source)))
        ->toHaveKey('locale')
        ->and(productSaveErrors(['name' => 'Drill 2', 'slug' => 'drill-2'], null, new NewTranslation('en', $source)))
        ->toHaveKey('locale');

    $taken->delete();

    expect(productSaveErrors(['name' => 'Дриль 2', 'slug' => 'dryl-2'], null, new NewTranslation('uk', $source))['locale'] ?? [])
        ->toBe([__('hata::resources.translations.taken')]);
});

it('refuses a language the group took between the check and the insert', function () {
    $source = storedProduct('Drill');
    $resource = new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function beforeCreate(Model $record, array $data): void
        {
            $this->beforeSave($record, $data);
        }

        public function beforeSave(Model $record, array $data): void
        {
            // Another save of the same language committed after this one was checked.
            Product::query()->create(['name' => 'Дриль', 'slug' => 'dryl-other', 'locale' => 'uk', 'translation_group' => $record->getAttribute('translation_group')]);
        }
    };

    expect(productSaveErrors(['name' => 'Дриль 2', 'slug' => 'dryl-2'], null, new NewTranslation('uk', $source), $resource))
        ->toBe(['locale' => [__('hata::resources.translations.taken')]])
        ->and(Product::withTrashed()->where('locale', 'uk')->count())->toBe(0);
});

it('refuses an inactive language for a new record', function () {
    $source = storedProduct('Drill');

    expect(productSaveErrors(['name' => 'Bohrer', 'slug' => 'bohrer'], null, new NewTranslation('de', $source)))->toHaveKey('locale')
        ->and(productSaveErrors(['name' => 'Bohrer', 'slug' => 'bohrer'], null, new NewTranslation('fr')))->toHaveKey('locale')
        ->and(Product::query()->count())->toBe(1);
});

it('keeps a record in a switched-off language editable', function () {
    $record = storedProduct('Bohrer', 'de');

    expect(saveProduct(['name' => 'Bohrer 2', 'slug' => 'bohrer'], $record)->name)->toBe('Bohrer 2');
});

it('writes shared values to every translation, trashed ones too', function () {
    $en = storedProduct('Drill', more: ['code' => 'D-1']);
    $uk = storedProduct('Дриль', 'uk', $en->translation_group, ['code' => 'D-1']);
    $de = storedProduct('Bohrer', 'de', $en->translation_group, ['code' => 'D-1']);
    $de->delete();
    $stranger = storedProduct('Saw', more: ['code' => 'D-1']);

    saveProduct(['name' => 'Drill', 'slug' => 'drill', 'code' => 'D-2'], $en);

    expect(Product::withTrashed()->whereKey([$en->id, $uk->id, $de->id])->pluck('code')->unique()->all())->toBe(['D-2'])
        ->and($stranger->fresh()?->code)->toBe('D-1');

    // A translation saved by an editor writes its shared values to the group too.
    $pl = saveProduct(['name' => 'Дриль 2', 'slug' => 'dryl-2', 'code' => 'D-4'], null, new NewTranslation('uk', $stranger));

    expect($stranger->fresh()?->code)->toBe('D-4')
        ->and($pl->code)->toBe('D-4');
});

it('syncs the media usages of a shared media field on every translation', function () {
    $resource = new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function form(): array
        {
            return [...array_filter(parent::form(), fn ($field): bool => $field->name !== 'photo_id'), MediaFile::make('photo_id')->shared()];
        }
    };
    $photo = Media::factory()->image()->create();
    $en = storedProduct('Drill');
    $uk = storedProduct('Дриль', 'uk', $en->translation_group);

    saveProduct(['name' => 'Drill', 'slug' => 'drill', 'photo_id' => $photo->id], $en, resource: $resource);

    expect($uk->fresh()?->photo_id)->toBe($photo->id)
        ->and(MediaUsage::query()->where('media_id', $photo->id)->pluck('usable_id')->sort()->values()->all())->toBe([$en->id, $uk->id]);
});

it('keeps the siblings\' shared values when a creator saves a translation', function () {
    $en = storedProduct('Drill', more: ['code' => 'D-1']);

    $uk = saveProduct(['name' => 'Дриль', 'slug' => 'dryl', 'code' => 'FORGED'], null, new NewTranslation('uk', $en), productUser(['view', 'create']));

    expect($uk->code)->toBe('D-1')
        ->and($en->fresh()?->code)->toBe('D-1');
});

it('rolls the siblings back when the save fails', function () {
    $en = storedProduct('Drill', more: ['code' => 'D-1']);
    $uk = storedProduct('Дриль', 'uk', $en->translation_group, ['code' => 'D-1']);

    expect(fn () => saveProduct(['name' => 'Drill', 'slug' => 'drill', 'code' => 'D-2'], $en, alsoSave: fn () => throw new RuntimeException('card')))
        ->toThrow(FormCardFailed::class)
        ->and($en->fresh()?->code)->toBe('D-1')
        ->and($uk->fresh()?->code)->toBe('D-1');
});

it('limits related options and exists to the record\'s language', function () {
    $tools = storedCategory('Tools');
    $instrumenty = storedCategory('Інструменти', 'uk', $tools->translation_group);
    $field = ResourceForm::for(new ProductResource)->belongsTo('category');
    $newUk = (new Product)->setAttribute('locale', 'uk');

    expect($field?->options(new ProductResource, storedProduct('Drill')))->toBe([$tools->id => 'Tools'])
        ->and($field?->options(new ProductResource, $newUk))->toBe([$instrumenty->id => 'Інструменти'])
        ->and($field?->options(new ProductResource, null))->toBe([$tools->id => 'Tools'])
        ->and($field?->search(new ProductResource, $newUk, 'т'))->toBe([$instrumenty->id => 'Інструменти']);

    expect(productSaveErrors(['name' => 'Drill', 'slug' => 'drill', 'category_id' => (string) $instrumenty->id]))->toHaveKey('data.category_id')
        ->and(productSaveErrors(['name' => 'Дриль', 'slug' => 'dryl', 'category_id' => (string) $tools->id], null, new NewTranslation('uk')))->toHaveKey('data.category_id')
        ->and(saveProduct(['name' => 'Дриль', 'slug' => 'dryl', 'category_id' => (string) $instrumenty->id], null, new NewTranslation('uk'))->category_id)->toBe($instrumenty->id);
});

it('keeps a stored related record that is in the trash', function () {
    $drill = storedProduct('Drill');
    $saw = storedProduct('Saw');
    $inquiry = Inquiry::query()->create(['name' => 'Ann', 'product_id' => $drill->id]);
    $drill->delete();
    $field = ResourceForm::for(new InquiryResource)->belongsTo('product');
    $user = User::factory()->withPermissions(['admin.access', 'inquiries.view', 'inquiries.create', 'inquiries.edit'])->create();
    $save = fn (array $data, ?Model $record) => app(SaveRecord::class)->handle($user, new InquiryResource, $record, $data);

    expect($field?->options(new InquiryResource, $inquiry))->toBe([$saw->id => 'Saw (EN)'])
        ->and($save(['name' => 'Ann 2', 'product_id' => (string) $drill->id], $inquiry)->getAttribute('name'))->toBe('Ann 2')
        ->and(fn () => $save(['name' => 'Bob', 'product_id' => (string) $drill->id], null))->toThrow(ValidationException::class)
        ->and(fn () => $save(['name' => 'Ann 3', 'product_id' => (string) $drill->id], Inquiry::query()->create(['name' => 'Cy', 'product_id' => $saw->id])))->toThrow(ValidationException::class);
});

it('labels a translatable related record with its language for a model without translations', function () {
    $drill = storedProduct('Drill');
    $dryl = storedProduct('Дриль', 'uk', $drill->translation_group);
    $field = ResourceForm::for(new InquiryResource)->belongsTo('product');

    // Sorted by name in the database's collation, which may put Cyrillic first (PostgreSQL), so the order is not checked.
    expect($field?->options(new InquiryResource, null))->toEqual([$drill->id => 'Drill (EN)', $dryl->id => 'Дриль (UK)'])
        ->and($field?->search(new InquiryResource, null, 'дри'))->toBe([$dryl->id => 'Дриль (UK)'])
        ->and($field?->chosenLabel(new InquiryResource, null, $dryl->id))->toBe('Дриль (UK)');
});

it('checks unique within the language counting trashed rows', function () {
    storedProduct('Drill');
    $trashed = storedProduct('Дриль', 'uk', more: ['slug' => 'dryl']);
    $trashed->delete();

    expect(productSaveErrors(['name' => 'Drill 2', 'slug' => 'drill']))->toHaveKey('data.slug')
        ->and(productSaveErrors(['name' => 'Дриль 2', 'slug' => 'dryl'], null, new NewTranslation('uk')))->toHaveKey('data.slug')
        ->and(saveProduct(['name' => 'Дриль', 'slug' => 'drill'], null, new NewTranslation('uk'))->slug)->toBe('drill');
});

it('does not sync a relation across the group', function () {
    $tools = storedCategory('Tools');
    $garden = storedCategory('Garden');
    $instrumenty = storedCategory('Інструменти', 'uk', $tools->translation_group);
    $en = storedProduct('Drill', more: ['category_id' => $tools->id]);
    $uk = storedProduct('Дриль', 'uk', $en->translation_group, ['category_id' => $instrumenty->id]);

    saveProduct(['name' => 'Drill', 'slug' => 'drill', 'category_id' => (string) $garden->id], $en);

    expect($en->fresh()?->category_id)->toBe($garden->id)
        ->and($uk->fresh()?->category_id)->toBe($instrumenty->id);
});

it('runs the same queries for a resource without translations', function () {
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'machines.view', 'machines.create', 'machines.edit'])->create());
    Maker::query()->forceCreate(['name' => 'Bosch']);
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::test('hata::admin.resources.create', ['resource' => 'machines'])->assertSeeHtml('data-test="record-form"');

    expect(count(DB::getQueryLog()))->toBe(3);
});

/**
 * The products resource with one shared field, over a source whose code is `REAL`.
 */
function productsWithShared(Field $field): ProductResource
{
    return new class($field) extends ProductResource
    {
        public function __construct(private Field $field) {}

        public function key(): string
        {
            return 'products';
        }

        public function form(): array
        {
            return [TextInput::make('name')->required(), TextInput::make('slug')->required(), $this->field];
        }
    };
}

it('keeps the group\'s value of a shared field the form does not take, on a new translation', function (Closure $field) {
    $source = storedProduct('Drill', more: ['code' => 'REAL']);

    $new = saveProduct(['name' => 'Дриль', 'slug' => 'dryl', 'code' => 'FORGED'], translation: new NewTranslation('uk', $source), resource: productsWithShared($field()));

    expect($source->fresh()?->code)->toBe('REAL')
        ->and($new->fresh()?->code)->toBe('REAL');
})->with([
    'disabled, with a default' => [fn () => TextInput::make('code')->shared()->disabled()->default('NEW')],
    'disabled' => [fn () => TextInput::make('code')->shared()->disabled()],
    'hidden' => [fn () => TextInput::make('code')->shared()->hidden()],
    'not dehydrated' => [fn () => TextInput::make('code')->shared()->dehydrated(false)],
]);

it('gives a new record without a source the default of a disabled shared field', function () {
    $new = saveProduct(['name' => 'Drill', 'slug' => 'drill'], resource: productsWithShared(TextInput::make('code')->shared()->disabled()->default('NEW')));

    expect($new->fresh()?->code)->toBe('NEW');
});

it('writes a shared field the user may edit to the whole group from a new translation', function () {
    $source = storedProduct('Drill', more: ['code' => 'REAL']);

    $new = saveProduct(['name' => 'Дриль', 'slug' => 'dryl', 'code' => 'CHANGED'], translation: new NewTranslation('uk', $source), resource: productsWithShared(TextInput::make('code')->shared()));

    expect($source->fresh()?->code)->toBe('CHANGED')
        ->and($new->fresh()?->code)->toBe('CHANGED');
});

it('shows and keeps the group\'s value of a disabled shared field on the create page', function () {
    app(Resources::class)->register(productsWithShared(TextInput::make('code')->shared()->disabled()->default('NEW')));
    $source = storedProduct('Drill', more: ['code' => 'REAL']);
    test()->actingAs(productUser());

    Livewire::withQueryParams(['from' => (string) $source->id, 'locale' => 'uk'])
        ->test('hata::admin.resources.create', ['resource' => 'products'])
        ->assertSet('data.code', 'REAL')
        ->set('data.name', 'Дриль')
        ->set('data.slug', 'dryl')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::query()->pluck('code')->all())->toBe(['REAL', 'REAL']);
});

it('keeps the group\'s value of a shared field of a content type the form does not take', function (Closure $field) {
    app(ContentTypes::class)->register(new class($field()) extends ProductsType
    {
        public function __construct(private Field $field) {}

        public function fields(): array
        {
            return [$this->field];
        }
    });
    $source = Entry::factory()->inLocale('en')->create(['type' => 'products', 'slug' => 'drill', 'path' => 'drill', 'shared' => ['price' => 'REAL']]);

    $new = saveEntry(User::factory()->withRole('super-admin')->create(), 'products', 'uk', ['title' => 'Дриль', 'slug' => 'dryl'], source: $source);

    expect($source->fresh()?->shared)->toBe(['price' => 'REAL'])
        ->and($new->fresh()?->shared)->toBe(['price' => 'REAL']);
})->with([
    'hidden' => [fn () => TextInput::make('price')->shared()->hidden()],
    'not dehydrated' => [fn () => TextInput::make('price')->shared()->dehydrated(false)],
]);
