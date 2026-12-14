<?php

use Hata\Enums\EntryState;
use Hata\Enums\EntryStatus;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Resources\Translations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\Resources\Inquiry;
use Tests\Fixtures\Resources\InquiryResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Note;
use Tests\Fixtures\Resources\NoteResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductCategory;
use Tests\Fixtures\Resources\ProductCategoryResource;
use Tests\Fixtures\Resources\ProductResource;

/**
 * A resource of the model under the key `capability-things` whose form holds the fields in `$fields`.
 *
 * @param  class-string<Model>  $model
 * @param  list<mixed>  $fields
 */
function capabilityResource(string $model, array $fields): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Machine::class;

        /** @var list<mixed> */
        public array $declared = [];

        public function key(): string
        {
            return 'capability-things';
        }

        public function form(): array
        {
            return $this->declared;
        }

        public function table(): array
        {
            return [];
        }
    };

    $resource::$model = $model;
    $resource->declared = $fields;

    return $resource;
}

it('adds the translation columns and index', function () {
    expect(Schema::hasColumns('fixture_products', ['locale', 'translation_group']))->toBeTrue()
        ->and(Schema::hasColumns('fixture_product_categories', ['locale', 'translation_group']))->toBeTrue();

    $group = (string) Str::ulid();
    ProductCategory::query()->create(['name' => 'Tools', 'locale' => 'en', 'translation_group' => $group]);

    expect(fn () => ProductCategory::query()->create(['name' => 'Tools again', 'locale' => 'en', 'translation_group' => $group]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('adds the publishing columns', function () {
    expect(Schema::hasColumns('fixture_products', ['status', 'published_at']))->toBeTrue();

    $product = Product::query()->create(['name' => 'Drill', 'slug' => 'drill']);

    expect($product->refresh()->status)->toBe(EntryStatus::Draft)
        ->and($product->published_at)->toBeNull();
});

it('fills a group and the default language on create', function () {
    $category = ProductCategory::query()->create(['name' => 'Tools']);
    $other = ProductCategory::query()->create(['name' => 'Garden', 'locale' => 'uk', 'translation_group' => '01JFAKEGR0UP00000000000000']);

    expect($category->locale)->toBe('en')
        ->and(Str::isUlid($category->translation_group))->toBeTrue()
        ->and($other->locale)->toBe('uk')
        ->and($other->translation_group)->toBe('01JFAKEGR0UP00000000000000');
});

it('lists a record\'s translations without a query per record', function () {
    $groups = [];

    foreach (['Drill', 'Saw', 'Hammer'] as $name) {
        $english = Product::query()->create(['name' => $name, 'slug' => Str::slug($name)]);
        Product::query()->create(['name' => $name.' (uk)', 'slug' => Str::slug($name), 'locale' => 'uk', 'translation_group' => $english->translation_group]);
        $groups[] = $english->translation_group;
    }

    $trashed = Product::query()->create(['name' => 'Drill (de)', 'slug' => 'drill', 'locale' => 'de', 'translation_group' => $groups[0]]);
    $trashed->delete();

    DB::enableQueryLog();
    $products = Product::query()->inLocale('en')->with('groupRecords')->get();
    $translations = $products->map(fn (Product $product): array => $product->translations()->pluck('locale')->all());
    $ukrainian = $products->first()?->translationIn('uk');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(2)
        ->and($products)->toHaveCount(3)
        ->and($translations->all())->toBe([['uk'], ['uk'], ['uk']])
        ->and($products->first()?->groupRecords)->toHaveCount(2)
        ->and($ukrainian?->locale)->toBe('uk')
        ->and($products->first()?->translationIn('de'))->toBeNull();
});

it('derives the state of a published record', function (array $attributes, EntryState $state) {
    $product = Product::query()->create(['name' => 'Drill', 'slug' => 'drill', ...$attributes]);

    expect($product->state())->toBe($state)
        ->and(Product::query()->inState($state)->pluck('id')->all())->toBe([$product->id])
        ->and($product->isPublic())->toBe($state === EntryState::Published);
})->with([
    'a draft' => [fn () => ['status' => EntryStatus::Draft, 'published_at' => now()->subDay()], EntryState::Draft],
    'published with a past date' => [fn () => ['status' => EntryStatus::Published, 'published_at' => now()->subDay()], EntryState::Published],
    'published with a future date' => [fn () => ['status' => EntryStatus::Published, 'published_at' => now()->addDay()], EntryState::Scheduled],
    'published with no date' => [fn () => ['status' => EntryStatus::Published, 'published_at' => null], EntryState::Draft],
]);

it('scopes public records', function () {
    $live = Product::query()->create(['name' => 'Drill', 'slug' => 'drill', 'status' => EntryStatus::Published, 'published_at' => now()->subHour()]);
    Product::query()->create(['name' => 'Saw', 'slug' => 'saw', 'status' => EntryStatus::Published, 'published_at' => now()->addHour()]);
    Product::query()->create(['name' => 'Hammer', 'slug' => 'hammer']);
    $trashed = Product::query()->create(['name' => 'Axe', 'slug' => 'axe', 'status' => EntryStatus::Published, 'published_at' => now()->subHour()]);
    $trashed->delete();

    expect(Product::query()->public()->pluck('id')->all())->toBe([$live->id])
        ->and($trashed->isPublic())->toBeFalse();
});

it('registers a model with soft deletes', function () {
    $resources = app(Resources::class);
    $resources->register(new NoteResource);
    $resources->register(new ProductCategoryResource);
    $resources->register(new ProductResource);
    $resources->register(new InquiryResource);

    $notes = $resources->get('notes');
    $products = $resources->get('products');
    $categories = $resources->get('product-categories');
    $inquiries = $resources->get('inquiries');

    expect([$notes->isTranslatable(), $notes->publishes(), $notes->trashes()])->toBe([false, false, true])
        ->and([$products->isTranslatable(), $products->publishes(), $products->trashes()])->toBe([true, true, true])
        ->and([$categories->isTranslatable(), $categories->publishes(), $categories->trashes()])->toBe([true, false, false])
        ->and([$inquiries->isTranslatable(), $inquiries->publishes(), $inquiries->trashes()])->toBe([false, false, false])
        ->and((new MachineResource)->isTranslatable())->toBeFalse()
        ->and(Note::query()->create(['title' => 'Call back'])->getAttribute('locale'))->toBeNull()
        ->and(Inquiry::query()->create(['name' => 'Ann'])->exists)->toBeTrue();
});

it('refuses shared on a model without translations', function () {
    expect(fn () => app(Resources::class)->register(capabilityResource(Machine::class, [TextInput::make('model')->shared()])))
        ->toThrow(ResourceRegistrationException::class, 'The field [model] of the resource [capability-things] is shared(), but its model ['.Machine::class.'] has no translations: add the Translatable trait and $table->translatable(), or remove shared().');
});

it('refuses a shared relationship to a translatable model', function () {
    expect(fn () => app(Resources::class)->register(capabilityResource(Product::class, [Select::make('category_id')->relationship('category', 'name')->shared()])))
        ->toThrow(ResourceRegistrationException::class, 'The field [category_id] of the resource [capability-things] is shared(), but it chooses a record of ['.ProductCategory::class.'], which has a record per language: each translation points at the record of its own language. Remove shared().');
});

it('accepts a shared relationship to a model without translations', function () {
    $resource = capabilityResource(ProductCategory::class, [Select::make('parent_id')->relationship('parent', 'name'), TextInput::make('position')->numeric()->shared()]);

    app(Resources::class)->register($resource);

    expect(app(Resources::class)->get('capability-things'))->toBe($resource);
});

it('refuses a shared repeater', function (Closure $field) {
    expect(fn () => app(Resources::class)->register(capabilityResource(Product::class, [$field()])))
        ->toThrow(ResourceRegistrationException::class, 'The field [specs] of the resource [capability-things] is shared(), but its rows belong to each translation. Remove shared().');
})->with([
    'a relationship repeater' => [fn () => Repeater::make('specs')->relationship()->schema([TextInput::make('name')])->shared()],
    'a repeater of rows' => [fn () => Repeater::make('specs')->schema([TextInput::make('name')])->shared()],
]);

it('backfills an existing table', function () {
    Schema::create('notes_backfill', function (Blueprint $table) {
        $table->id();
        $table->string('title');
    });
    DB::table('notes_backfill')->insert([['title' => 'One'], ['title' => 'Two'], ['title' => 'Three']]);

    Schema::table('notes_backfill', fn (Blueprint $table) => $table->translatable(nullable: true));
    Translations::fill('notes_backfill');

    $rows = DB::table('notes_backfill')->orderBy('id')->get();

    expect($rows->pluck('locale')->all())->toBe(['en', 'en', 'en'])
        ->and($rows->pluck('translation_group')->unique())->toHaveCount(3)
        ->and($rows->every(fn (object $row): bool => Str::isUlid($row->translation_group)))->toBeTrue();

    DB::table('notes_backfill')->insert(['title' => 'Four']);
    $before = $rows->pluck('translation_group')->all();
    Translations::fill('notes_backfill', 'uk');
    $after = DB::table('notes_backfill')->orderBy('id')->get();

    expect($after->take(3)->pluck('translation_group')->all())->toBe($before)
        ->and($after->last()->locale)->toBe('uk');
});

it('tells a public record of a publishable model without the trash', function () {
    $record = new class extends Model
    {
        use Publishable;
    };
    $record->forceFill(['status' => EntryStatus::Published, 'published_at' => now()->subDay()]);

    expect($record->isPublic())->toBeTrue()
        ->and($record->forceFill(['status' => EntryStatus::Draft])->isPublic())->toBeFalse();
});
