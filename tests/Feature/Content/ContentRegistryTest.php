<?php

use Hata\Content\Types\PagesType;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\Field;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\PublicAddress;
use Hata\Resources\ResourceForm;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\ProductsType;

beforeEach(function () {
    $this->types = app(ContentTypes::class);
    $this->types->register(new ProductsType);
    $this->products = $this->types->get('products');
});

test('pages is registered as a hierarchical type with no base and no fields', function () {
    $pages = $this->types->get('pages');

    expect($pages)->toBeInstanceOf(PagesType::class)
        ->and($pages->hierarchical())->toBeTrue()
        ->and($pages->base('en'))->toBeNull()
        ->and($pages->fields())->toBe([])
        ->and($pages->perPage())->toBe(20)
        ->and($pages->permission('edit'))->toBe('pages.edit')
        ->and($pages->modelLabel())->toBe('Page')
        ->and($pages->pluralModelLabel())->toBe('Pages');
});

test('the types listed in the config are registered in that order', function () {
    config(['hata.content.types' => [ProductsType::class, PagesType::class]]);
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);

    expect(array_keys(app(ContentTypes::class)->all()))->toBe(['products', 'pages']);
});

test('a config cache built before the list of types existed keeps the pages', function () {
    config(['hata.content.types' => null]);
    app()->forgetInstance(PermissionRegistry::class);
    app()->forgetInstance(ContentTypes::class);

    expect(array_keys(app(ContentTypes::class)->all()))->toBe(['pages']);
});

test('the route pattern matches registered keys only', function () {
    $pattern = '#^(?:'.(new ContentTypes(new PermissionRegistry))->register(new PagesType)->pattern().')$#';

    expect(preg_match($pattern, 'pages'))->toBe(1)
        ->and(preg_match($pattern, 'page'))->toBe(0)
        ->and(preg_match($pattern, 'pagesx'))->toBe(0)
        ->and(preg_match('#^(?:'.(new ContentTypes)->pattern().')$#', 'pages'))->toBe(0);
});

test('an unknown key gives null or throws', function () {
    expect($this->types->find('nope'))->toBeNull()
        ->and(fn () => $this->types->get('nope'))->toThrow(InvalidArgumentException::class);
});

test('a key that is already another part\'s permission group is refused', function () {
    app(PermissionRegistry::class)->register('products-owned', ['view'], 'hata_permissions');

    $type = new class extends ProductsType
    {
        public function key(): string
        {
            return 'products-owned';
        }
    };

    expect(fn () => (new ContentTypes)->register($type))
        ->toThrow(InvalidArgumentException::class, 'The content type [products-owned] cannot be registered: its key is already the permission group [products-owned]')
        ->and(fn () => (new ContentTypes)->register(new class extends ProductsType
        {
            public function key(): string
            {
                return 'users';
            }
        }))->toThrow(InvalidArgumentException::class, 'its key is already the permission group [users]');
});

test('a relationship field is refused: only a resource\'s form may hold one', function (Field $field, string $kind) {
    $type = new class($field) extends ProductsType
    {
        public function __construct(private Field $field) {}

        public function key(): string
        {
            return 'products-related';
        }

        public function fields(): array
        {
            return [$this->field];
        }
    };

    expect(fn () => (new ContentTypes)->register($type))
        ->toThrow(InvalidArgumentException::class, "The field [{$field->name}] of the content type [products-related] is a relationship field ({$kind})");
})->with([
    'a relationship Select' => [fn () => Select::make('maker_id')->relationship('maker', 'name'), 'BelongsToSelect'],
    'a relationship Repeater' => [fn () => Repeater::make('specs')->relationship()->schema([TextInput::make('name')]), 'HasManyRepeater'],
]);

test('a key cannot be registered twice', function () {
    expect(fn () => $this->types->register(new ProductsType))
        ->toThrow(InvalidArgumentException::class, 'already registered');
});

test('a base must be one slug in every language of the catalogue', function (?string $base, bool $valid) {
    $type = new class($base) extends ProductsType
    {
        public function __construct(private readonly ?string $ukBase) {}

        public function key(): string
        {
            return 'catalogue';
        }

        public function base(string $locale): ?string
        {
            return $locale === 'uk' ? $this->ukBase : 'catalogue';
        }
    };

    $types = (new ContentTypes)->register($type);

    if ($valid) {
        $types->assertValidBases();

        expect($types->find('catalogue'))->toBe($type);
    } else {
        expect(fn () => $types->assertValidBases())->toThrow(InvalidArgumentException::class, 'in [uk] is not a slug');
    }
})->with([
    'a slug' => ['katalog', true],
    'the root' => [null, true],
    'two segments' => ['katalog/novyi', false],
    'a leading slash' => ['/katalog', false],
    'a capital letter' => ['Katalog', false],
    'a trailing newline' => ["katalog\n", false],
    'empty' => ['', false],
]);

test('a type with its own public address is held to that address\'s bases, not to base()', function () {
    $type = fn (string $key, string $base): ProductsType => new class($key, $base) extends ProductsType
    {
        public function __construct(private readonly string $ownKey, private readonly string $own) {}

        public function key(): string
        {
            return $this->ownKey;
        }

        public function base(string $locale): ?string
        {
            return '/not used/';
        }

        public function publicAddress(): ?PublicAddress
        {
            return PublicAddress::base(['en' => $this->own]);
        }
    };

    (new ContentTypes)->register($type('goods', 'goods'))->assertValidBases();

    expect(fn () => (new ContentTypes)->register($type('wares', 'Wares'))->assertValidBases())->toThrow(InvalidArgumentException::class, 'in [en] is not a slug');
});

test('the four permissions of pages exist after a sync and the editor has them', function () {
    seedRolesAndPermissions();

    $names = ['pages.view', 'pages.create', 'pages.edit', 'pages.delete'];

    expect(Permission::whereIn('name', $names)->count())->toBe(4)
        ->and(Role::findByName('editor')->hasAllPermissions($names))->toBeTrue()
        ->and(Role::findByName('author')->hasAnyPermission($names))->toBeFalse()
        ->and(app(PermissionRegistry::class)->groups()['pages'])->toBe($names);
});

test('a type registered after the providers booted still gets its four permissions', function () {
    seedRolesAndPermissions();

    $names = ['products.view', 'products.create', 'products.edit', 'products.delete'];

    expect(app(PermissionRegistry::class)->groups()['products'])->toBe($names)
        ->and(Permission::whereIn('name', $names)->count())->toBe(4);
});

test('every field kind round-trips between the form and storage', function () {
    $cases = [
        'subtitle' => ['  Hi ', 'Hi', 'Hi'],
        'summary' => ['Short', 'Short', 'Short'],
        'details' => ['<p>x</p>', '<p>x</p>', '<p>x</p>'],
        'price' => ['12.5', 12.5, 12.5],
        'released' => ['2026-11-14', '2026-11-14', '2026-11-14'],
        'featured' => [true, true, true],
        'size' => ['l', 'l', 'l'],
        'cover' => ['7', 7, 7],
        'photos' => [['3', '5'], [3, 5], [3, 5]],
    ];

    foreach ($cases as $name => [$form, $stored, $back]) {
        $field = $this->products->field($name);

        expect($field->toStorage($form))->toBe($stored, $name)
            ->and($field->toForm($stored))->toBe($back, $name)
            ->and($field->validationRules())->not->toBeEmpty($name);
    }
});

test('empty form values are stored as null, a toggle as false', function () {
    $empty = fn (string $name) => $this->products->field($name)->toStorage('');

    expect($empty('subtitle'))->toBeNull()
        ->and($empty('price'))->toBeNull()
        ->and($empty('released'))->toBeNull()
        ->and($empty('size'))->toBeNull()
        ->and($empty('cover'))->toBeNull()
        ->and($this->products->field('featured')->toStorage(null))->toBeFalse()
        ->and($this->products->field('photos')->toStorage(null))->toBe([])
        ->and($this->products->field('price')->toForm(null))->toBe('');
});

test('a malformed date is stored as null, never an exception', function () {
    expect($this->products->field('released')->toStorage('2026-13-45'))->toBeNull()
        ->and($this->products->field('released')->toStorage('not a date'))->toBeNull()
        ->and($this->products->field('released')->toStorage('2026-02-03'))->toBe('2026-02-03');
});

test('rules reflect required and the select options', function () {
    expect($this->products->field('price')->validationRules())->toContain('required')
        ->and($this->products->field('subtitle')->validationRules())->toContain('nullable');

    $validator = validator(['size' => 'xl'], ['size' => $this->products->field('size')->validationRules()]);

    expect($validator->fails())->toBeTrue();
});

test('shared and local fields are split by the shared flag', function () {
    expect(array_map(fn ($f) => $f->name, $this->products->sharedFields()))->toBe(['price'])
        ->and($this->products->localFields())->toHaveCount(8);
});

test('media ids come from media and gallery fields only', function () {
    expect($this->products->field('photos')->mediaIds([3, 5]))->toBe([3, 5])
        ->and($this->products->field('cover')->mediaIds(9))->toBe([9])
        ->and($this->products->field('cover')->mediaIds(null))->toBe([])
        ->and($this->products->field('subtitle')->mediaIds('3'))->toBe([])
        ->and(Gallery::make('g')->mediaIds('nope'))->toBe([]);
});

test('every field names a view', function () {
    foreach ($this->products->fields() as $field) {
        expect($field->view())->toBeString()->not->toBeEmpty();
    }
});

test('every content type of the site has a valid base in every language', function () {
    $types = new ContentTypes(new PermissionRegistry);

    // The file, not the config: tests run with the pages type alone.
    foreach ((require Hata::path('config/hata.php'))['content']['types'] as $class) {
        $types->register(app($class));
    }

    $types->assertValidBases();

    expect($types->all())->not->toBeEmpty();
});

test('a type whose own form mixes local and shared fields in one column is refused when its form is built', function (Closure $extra) {
    $type = new class extends ProductsType
    {
        public static ?Closure $extra = null;

        public function key(): string
        {
            return 'mixed-products';
        }

        public function form(): array
        {
            return [...parent::form(), (self::$extra)()];
        }
    };
    $type::$extra = $extra;
    $this->types->register($type);

    expect(fn () => ResourceForm::for($type))->toThrow(ResourceRegistrationException::class);
})->with([
    'a local field in the shared column' => [fn () => TextInput::make('shared.note')],
    'a shared field in the local column' => [fn () => TextInput::make('fields.note')->shared()],
    'a field a resource form does not take' => [fn () => TextInput::make('code_note')->translatable()],
]);
