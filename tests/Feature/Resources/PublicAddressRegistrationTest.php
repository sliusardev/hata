<?php

use Hata\Content\Types\PagesType;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\ProductsType;
use Tests\Fixtures\Resources\CatalogItem;
use Tests\Fixtures\Resources\CatalogItemResource;
use Tests\Fixtures\Resources\CatalogSection;
use Tests\Fixtures\Resources\CatalogSectionResource;
use Tests\Fixtures\Resources\Dealer;
use Tests\Fixtures\Resources\DealerResource;
use Tests\Fixtures\Resources\Machine;

/**
 * A resource with public pages, for the refusals: the model, the address, the form and the replaced public pages
 * are the test's.
 *
 * @param  class-string<Model>  $model
 * @param  list<Field>|null  $form
 * @param  array<mixed>  $pages
 */
function publicResource(?PublicAddress $address, string $model = Dealer::class, string $key = 'gadgets', ?array $form = null, array $pages = []): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Dealer::class;

        public string $resourceKey = 'gadgets';

        public ?PublicAddress $address = null;

        /** @var list<Field> */
        public array $fields = [];

        /** @var array<mixed> */
        public array $pages = [];

        public function key(): string
        {
            return $this->resourceKey;
        }

        public function form(): array
        {
            return $this->fields;
        }

        public function table(): array
        {
            return [];
        }

        public function publicAddress(): ?PublicAddress
        {
            return $this->address;
        }

        public function getPublicPages(): array
        {
            return $this->pages;
        }
    };

    $resource::$model = $model;
    $resource->resourceKey = $key;
    $resource->address = $address;
    $resource->fields = $form ?? [TextInput::make('name')->required()];
    $resource->pages = $pages;

    return $resource;
}

/**
 * Expects the registration to be refused with a message naming the resource and containing each of `$reasons`.
 */
function expectRefused(Resource $resource, string ...$reasons): void
{
    expect(fn () => app(Resources::class)->register($resource))
        ->toThrow(function (ResourceRegistrationException $exception) use ($resource, $reasons) {
            expect($exception->getMessage())->toContain("[{$resource->key()}]");

            foreach ($reasons as $reason) {
                expect($exception->getMessage())->toContain($reason);
            }
        });
}

it('refuses a base that is not one slug', function () {
    expectRefused(publicResource(PublicAddress::base('Catalog')), '[Catalog]', 'not a slug');
    expectRefused(publicResource(PublicAddress::base(['en' => 'a/b'])), '[a/b]', 'not a slug');
});

it('refuses a base a content type holds', function () {
    app(ContentTypes::class)->register(new ProductsType);

    expectRefused(publicResource(PublicAddress::base('products')), '[products]', 'claimed');
});

it('refuses a base another resource holds', function () {
    app(Resources::class)->register(new DealerResource);

    expectRefused(publicResource(PublicAddress::base(['uk' => 'dealers']), Machine::class), '[dealers]', '[dealers]');
});

it('refuses a second resource with public pages on one model', function () {
    app(Resources::class)->register(new DealerResource);

    expectRefused(publicResource(PublicAddress::base('featured-dealers')), '['.Dealer::class.']', 'through the resource [dealers]', 'one address');
});

it('refuses a reserved base', function () {
    expectRefused(publicResource(PublicAddress::base('admin')), '[admin]', 'reserved');
    expectRefused(publicResource(PublicAddress::base(['en' => 'uk'])), '[uk]', 'reserved');
});

it('refuses an address under a resource without public pages', function () {
    expectRefused(publicResource(PublicAddress::under(SectionResourceWithoutAddress::class, 'section'), CatalogItem::class), 'no public address');
});

it('refuses an address under a resource that is not registered', function () {
    expectRefused(publicResource(PublicAddress::under(CatalogSectionResource::class, 'section'), CatalogItem::class), 'not registered');
});

it('refuses addresses under each other', function () {
    expectRefused(new LoopedItemResource, 'cycle');
});

it('refuses a tree through a relation to another model', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets')->nestedIn('maker'), Machine::class), '[maker]', 'BelongsTo');
});

it('refuses a tree through a relation that is not a BelongsTo', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets')->nestedIn('specs'), Machine::class), '[specs]', 'BelongsTo');
});

it('refuses a translatable resource under one that is not', function () {
    app(Resources::class)->register(new DealerResource);

    expectRefused(publicResource(PublicAddress::under(DealerResource::class, 'section'), CatalogItem::class), 'translat');
});

it('refuses a model without the public address trait', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets'), Machine::class), 'HasPublicAddress');
});

it('refuses a form that declares the slug or the path', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets'), form: [TextInput::make('name'), TextInput::make('slug')]), '[slug]');
    expectRefused(publicResource(PublicAddress::base('gadgets'), form: [TextInput::make('name'), TextInput::make('path')]), '[path]');
});

it('refuses a public field the form does not have', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets')->fields(['name', 'nope'])), '[nope]');
});

it('refuses a replaced public page other than show and list', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets'), pages: ['edit' => InvokablePublicPage::class]), '[edit]');
});

it('refuses a replaced public page that is not invokable', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets'), pages: ['show' => stdClass::class]), '[show]', 'invokable');
});

it('refuses replaced public pages on a resource without public pages', function () {
    expectRefused(publicResource(null, pages: ['show' => InvokablePublicPage::class]), 'getPublicPages()', 'no publicAddress()');

    expect(app(Resources::class)->find('gadgets'))->toBeNull();
});

it('refuses a tree through a method of Eloquent\'s model without calling it', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets')->nestedIn('save')), '[save]', 'BelongsTo');

    expect(Dealer::query()->count())->toBe(0);
});

it('refuses a tree through a trait method without calling it', function () {
    DB::enableQueryLog();

    expectRefused(publicResource(PublicAddress::base('gadgets')->nestedIn('restore'), CatalogSection::class), '[restore]', 'return type');

    expect(array_filter(DB::getQueryLog(), fn (array $query): bool => ! str_starts_with(strtolower($query['query']), 'select')))->toBe([]);
});

it('refuses a relation method without a BelongsTo return type', function () {
    expectRefused(publicResource(PublicAddress::base('gadgets')->nestedIn('owner'), UntypedDealer::class), '[owner]', 'return type');
});

it('keeps the checked address in the registry and builds it once', function () {
    $resources = app(Resources::class);
    $resources->register($dealers = new DealerResource);
    $resources->register(publicResource(null, key: 'plain'));

    expect($resources->address($dealers))->toBe($resources->address('dealers'))
        ->and($resources->address('dealers')?->baseFor('en'))->toBe('dealers')
        ->and($resources->address('plain'))->toBeNull()
        ->and($resources->address('missing'))->toBeNull();
});

it('accepts the three fixture resources and orders the base-sharing chain', function () {
    $resources = app(Resources::class);
    $resources->register($sections = new CatalogSectionResource);
    $resources->register($items = new CatalogItemResource);
    $resources->register($dealers = new DealerResource);
    $resources->register(publicResource(null, CatalogSection::class, 'plain-sections'));

    // content's pages register first (a content type is a public resource of `entries`)
    expect($resources->publicResources())->toBe([$resources->get('pages'), $sections, $items, $dealers])
        ->and($resources->sharingBase($items))->toBe([$sections, $items])
        ->and($resources->sharingBase($sections))->toBe([$sections, $items])
        ->and($resources->sharingBase($dealers))->toBe([$dealers])
        ->and($resources->baseOwner($items))->toBe($sections)
        ->and($resources->baseOwner($dealers))->toBe($dealers)
        ->and($resources->publicBases('en'))->toBe(['catalog', 'dealers'])
        ->and($resources->publicBases('uk'))->toBe(['kataloh', 'dealers'])
        ->and($resources->publicBases('pl'))->toBe(['dealers'])
        ->and($items->hasPublicPages())->toBeTrue()
        ->and($items->publicAddress()?->baseFor('en'))->toBeNull()
        ->and($items->publicAddress()?->publicFields())->toBe(['summary', 'drawing_id', 'gallery']);
});

it('reserves every resource base for pages at the root, in its own languages', function () {
    app(Resources::class)->register(new CatalogSectionResource);
    app(Resources::class)->register(new DealerResource);

    $paths = app(ResourcePaths::class);
    $pages = app(ContentTypes::class)->get(PagesType::KEY);

    expect($paths->isReserved($pages, 'en', null, 'catalog'))->toBeTrue()
        ->and($paths->isReserved($pages, 'uk', null, 'kataloh'))->toBeTrue()
        ->and($paths->isReserved($pages, 'en', null, 'kataloh'))->toBeFalse()
        ->and($paths->isReserved($pages, 'en', null, 'dealers'))->toBeTrue()
        ->and($paths->isReserved($pages, 'uk', null, 'dealers'))->toBeTrue()
        ->and($paths->isReserved($pages, 'en', null, 'about'))->toBeFalse();
});

it('stores the slug and the path, unique by language when the table has one, and the old paths', function () {
    $indexed = fn (string $table): array => array_map(fn (array $index): array => $index['columns'], Schema::getIndexes($table));
    $unique = fn (string $table): array => array_map(fn (array $index): array => $index['columns'], array_filter(Schema::getIndexes($table), fn (array $index): bool => $index['unique']));

    expect(Schema::hasColumns('fixture_catalog_items', ['slug', 'path']))->toBeTrue()
        ->and($unique('fixture_catalog_items'))->toContain(['locale', 'path'])
        ->and($unique('fixture_dealers'))->toContain(['path'])
        ->and($indexed('resource_redirects'))->toContain(['resource', 'locale', 'path'], ['record_key']);

    $dealer = Dealer::query()->create(['name' => 'North']);

    expect($dealer->refresh()->slug)->toBeNull()->and($dealer->path)->toBeNull();
});

it('refuses a second row at one path in one language in the database, and allows rows without a path', function () {
    $row = fn (string $locale, ?string $path): array => ['name' => 'Pumps', 'locale' => $locale, 'translation_group' => (string) Str::ulid(), 'slug' => $path, 'path' => $path];

    DB::table('fixture_catalog_sections')->insert([$row('en', 'pumps'), $row('uk', 'pumps'), $row('en', null), $row('en', null)]);
    DB::table('fixture_dealers')->insert([['name' => 'A', 'path' => null], ['name' => 'B', 'path' => null], ['name' => 'C', 'path' => 'north']]);

    // Each in a savepoint: on PostgreSQL a refused statement aborts the transaction around it.
    expect(fn () => DB::transaction(fn () => DB::table('fixture_catalog_sections')->insert($row('en', 'pumps'))))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('fixture_dealers')->insert(['name' => 'D', 'path' => 'north'])))->toThrow(UniqueConstraintViolationException::class);
});

it('indexes the path by language when an existing translatable table becomes sluggable', function () {
    Schema::create('fixture_old_catalog', function (Blueprint $table) {
        $table->id();
        $table->string('slug');
        $table->translatable();
    });

    Schema::table('fixture_old_catalog', function (Blueprint $table) {
        $table->sluggable(existingSlug: true);
    });

    $indexes = array_map(fn (array $index): array => $index['columns'], Schema::getIndexes('fixture_old_catalog'));

    expect(Schema::hasColumn('fixture_old_catalog', 'path'))->toBeTrue()
        ->and($indexes)->toContain(['locale', 'path'])
        ->and($indexes)->not->toContain(['path'])
        ->and(collect(Schema::getIndexes('fixture_old_catalog'))->firstWhere('columns', ['locale', 'path'])['unique'] ?? null)->toBeTrue();
});

/**
 * Its section is under its item and the item under its section.
 */
class LoopedSectionResource extends CatalogSectionResource
{
    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::under(LoopedItemResource::class, 'items');
    }
}

class LoopedItemResource extends CatalogItemResource
{
    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::under(LoopedSectionResource::class, 'section');
    }
}

/**
 * A resource of the tree's model without public pages.
 */
class SectionResourceWithoutAddress extends CatalogSectionResource
{
    public function publicAddress(): ?PublicAddress
    {
        return null;
    }
}

class InvokablePublicPage
{
    public function __invoke(): string
    {
        return 'own page';
    }
}

/**
 * A dealer whose relation method declares no return type.
 */
class UntypedDealer extends Dealer
{
    public function owner() // @phpstan-ignore missingType.return
    {
        return $this->belongsTo(Dealer::class, 'id');
    }
}

it('gives a resource object the address only when it is the class registered under its key', function () {
    $resources = app(Resources::class);
    $resources->register($sections = new CatalogSectionResource);
    $impostor = new class extends Resource
    {
        public static string $model = CatalogSection::class;

        public function key(): string
        {
            return (new CatalogSectionResource)->key();
        }

        public function form(): array
        {
            return [];
        }

        public function table(): array
        {
            return [];
        }
    };

    expect($resources->address($sections))->not->toBeNull()
        ->and($resources->address($sections->key()))->not->toBeNull()
        ->and($resources->address($impostor))->toBeNull();
});
