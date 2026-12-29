<?php

use App\Models\User;
use Hata\Content\BlocksResource;
use Hata\Content\ContentType;
use Hata\Exceptions\ResourceRegistrationException;
use Hata\Forms\Components\TextInput;
use Hata\Hata;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Maker;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\ModuleMachineResource;
use Tests\Fixtures\Resources\ModuleResourcesProvider;
use Tests\Fixtures\Resources\QuoteRequestResource;
use Tests\TestCase;

/**
 * A resource of the given model under the given key, for the refusals.
 */
function resourceOf(string $model, string $key = 'gadgets'): Resource
{
    $resource = new class extends Resource
    {
        public static string $model = Maker::class;

        public string $resourceKey = 'gadgets';

        public function key(): string
        {
            return $this->resourceKey;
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

    $resource::$model = $model;
    $resource->resourceKey = $key;

    return $resource;
}

test('the resources listed in the config are registered by their keys', function () {
    $resources = app(Resources::class);

    // Hata's own users, roles and public forms resources first (core: their own routes, outside the generic pattern)
    // the content types are resources too (kind `Content`), at their own addresses, and All blocks, the group of the block types
    expect(array_keys($resources->all()))->toBe(['users', 'roles', 'form-messages', 'forms', 'channels', 'outgoing-messages', 'payments', 'payment-gateways', 'redirects', 'makers', 'machines', 'offices', 'blocks', 'pages'])
        ->and($resources->get('machines'))->toBeInstanceOf(MachineResource::class)
        ->and($resources->find('nothing'))->toBeNull()
        ->and($resources->pattern())->toBe('makers|machines|offices')
        ->and($resources->forModel(Machine::class))->toBeInstanceOf(MachineResource::class)
        ->and($resources->forModel(new Maker))->toBeInstanceOf(MakerResource::class)
        ->and($resources->forModel(User::class))->toBeInstanceOf(UserResource::class);
});

test('an unknown key is refused by get()', function () {
    app(Resources::class)->get('nothing');
})->throws(InvalidArgumentException::class);

test('an empty registry has a pattern that matches nothing', function () {
    expect((new Resources(new PermissionRegistry))->pattern())->toBe('(?!)');
});

test('a key is the kebab plural of the class name without Resource', function () {
    $resource = new QuoteRequestResource;

    expect($resource->key())->toBe('quote-requests')
        ->and($resource->target())->toBe('resources.quote-requests')
        ->and($resource->permission('edit'))->toBe('quote-requests.edit');
});

test('a resource has its defaults', function () {
    $resource = app(Resources::class)->get('machines');

    expect($resource->navigationIcon())->toBe('table-cells')
        ->and($resource->navigationGroup())->toBe('data')
        ->and($resource->navigationSort())->toBe(100)
        ->and($resource->navigationParentItem())->toBeNull()
        ->and(app(Resources::class)->get('makers')->filters())->toBe([])
        ->and($resource->perPage())->toBe(25)
        ->and($resource->defaultSort())->toBe(['id', 'desc'])
        ->and($resource->getPages())->toBe([])
        ->and($resource->newModel())->toBeInstanceOf(Machine::class)
        ->and($resource->modelLabel())->toBe('Machine')
        ->and($resource->pluralModelLabel())->toBe('Machines');
});

test('a mistake in a resource is refused at registration', function (Closure $resource, string $message) {
    expect(fn () => app(Resources::class)->register($resource()))
        ->toThrow(ResourceRegistrationException::class, $message);
})->with([
    'a model class that does not exist' => [fn () => resourceOf('Tests\Fixtures\Resources\Nothing'), 'does not exist'],
    'a key already registered' => [fn () => resourceOf(Maker::class, 'makers'), 'already taken'],
    'a key of a permission group' => [fn () => resourceOf(Maker::class, 'users'), 'already taken'],
    'a key with other characters' => [fn () => resourceOf(Maker::class, 'Bad_Key'), 'Invalid resource key'],
    'a model whose key does not increment' => [fn () => resourceOf((new class extends Model
    {
        public $incrementing = false;
    })::class), 'auto-incrementing integer'],
    'a model with a string key' => [fn () => resourceOf((new class extends Model
    {
        protected $keyType = 'string';
    })::class), 'auto-incrementing integer'],
]);

test('a web request of a production site builds no model to register its resources', function () {
    $wrong = new class extends Model
    {
        public static int $boots = 0;

        public $incrementing = false;

        protected static function booted(): void
        {
            self::$boots++;
        }
    };
    $wrong::clearBootedModels();
    $wrong::$boots = 0;

    $console = new ReflectionProperty(app(), 'isRunningInConsole');
    $was = $console->getValue(app());
    $environment = app()->environment();

    try {
        $console->setValue(app(), false);
        app()->detectEnvironment(fn (): string => 'production');

        app(Resources::class)->register(resourceOf($wrong::class));
    } finally {
        $console->setValue(app(), $was);
        app()->detectEnvironment(fn (): string => $environment);
    }

    expect($wrong::$boots)->toBe(0)
        ->and(fn () => app(Resources::class)->register(resourceOf($wrong::class, 'others')))
        ->toThrow(ResourceRegistrationException::class, 'auto-incrementing integer');
});

test('a resource registers its permissions, labelled by the site', function () {
    $registry = app(PermissionRegistry::class);

    expect($registry->groups()['machines'])->toBe(['machines.view', 'machines.create', 'machines.edit', 'machines.delete'])
        ->and($registry->has('machines.edit'))->toBeTrue()
        ->and($registry->groupLabel('machines'))->toBe('Machines')
        ->and($registry->permissionLabel('machines.edit'))->toBe('Edit machines');
});

test('can() follows the permission of the action', function () {
    $editor = User::factory()->withPermissions(['machines.edit'])->create();
    $other = User::factory()->create();
    $resource = app(Resources::class)->get('machines');

    expect($resource->can('edit', $editor))->toBeTrue()
        ->and($resource->can('delete', $editor))->toBeFalse()
        ->and($resource->can('edit', $other))->toBeFalse();
});

test('a record is named by its first Text field, else by its key', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Bosch']);
    $nameless = Maker::query()->forceCreate(['name' => '']);

    $numbered = new class extends Resource
    {
        public static string $model = Maker::class;

        public function form(): array
        {
            return [TextInput::make('id')->numeric()];
        }

        public function table(): array
        {
            return [];
        }
    };

    expect(app(Resources::class)->get('makers')->getRecordTitle($maker))->toBe('Bosch')
        ->and(app(Resources::class)->get('makers')->getRecordTitle($nameless))->toBe("#{$nameless->id}")
        ->and($numbered->getRecordTitle($maker))->toBe("#{$maker->id}");
});

test('a module that adds a resource through Hata::resources() in its boot() gets its pages and its menu item', function () {
    seedRolesAndPermissions();
    $user = User::factory()->withRole('super-admin')->create();
    $pdo = DB::connection()->getPdo();

    TestCase::$moduleProviders = [ModuleResourcesProvider::class];

    try {
        // A second application, booted with the module's provider after Hata's, over this test's database.
        $app = $this->createApplication();
        $app['db']->connection()->setPdo($pdo);

        $routes = $app['router']->getRoutes();
        $index = $routes->match(Request::create('/admin/resources/module-machines'));

        expect(Hata::resources())->toBe($app->make(Resources::class))
            ->and($app->make(Resources::class)->find('module-machines'))->toBeInstanceOf(ModuleMachineResource::class)
            ->and($index->getName())->toBe('admin.resources.index')
            ->and($index->parameter('resource'))->toBe('module-machines')
            ->and($routes->match(Request::create('/admin/resources/module-machines/create'))->getName())->toBe('admin.resources.create')
            ->and($app->make(PermissionRegistry::class)->groups())->toHaveKey('module-machines')
            ->and(collect($app->make(AdminMenu::class)->for($user)['data']['items'] ?? [])->pluck('key')->all())->toContain('resources.module-machines');
    } finally {
        TestCase::$moduleProviders = [];
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Container::setInstance($this->app);
    }
});

it('keeps the key blocks for Hata\'s All blocks: no site content type or resource takes it', function () {
    $type = new class extends ContentType
    {
        public function key(): string
        {
            return 'blocks';
        }

        public function modelLabel(): string
        {
            return 'Block';
        }

        public function navigationIcon(): string
        {
            return 'cube';
        }

        public function hierarchical(): bool
        {
            return false;
        }

        public function base(string $locale): ?string
        {
            return 'blocks';
        }
    };

    expect(fn () => app(ContentTypes::class)->register($type))
        ->toThrow(InvalidArgumentException::class, "The key [blocks] is Hata's own: All blocks")
        ->and(fn () => app(Resources::class)->register($type))
        ->toThrow(ResourceRegistrationException::class, "The key [blocks] is Hata's own: All blocks")
        ->and(app(Resources::class)->get('blocks'))->toBeInstanceOf(BlocksResource::class);
});
