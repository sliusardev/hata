<?php

use App\Hata\Resources\EquipmentResource;
use App\Hata\Resources\GadgetResource;
use App\Models\Equipment;
use Hata\Console\Commands\MakeResource;
use Hata\Forms\Components\DatePicker;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Hata;
use Hata\Resources\Resources;
use Hata\Support\Config\HataConfig;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\Resources\ResourceGenerator;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo as BelongsToRelation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Console\ResourceMakeCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MakerResource;
use Tests\Fixtures\Resources\Office;

/**
 * The generator works on a copy of the host fixture (tests/fixtures/host) with Hata's config published into it and
 * the suite's own site language files (workbench/lang, which already hold the fixture resources' lines), so a change
 * to their shape that it cannot follow fails here.
 */
beforeEach(function () {
    $this->root = sys_get_temp_dir().'/make-resource-'.Str::random(12);

    File::copyDirectory(dirname(__DIR__, 2).'/fixtures/host', $this->root);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    File::copyDirectory(dirname(__DIR__, 3).'/workbench/lang', $this->root.'/lang');

    $this->app->bind(ResourceGenerator::class, fn ($app): ResourceGenerator => new ResourceGenerator(
        $app->make(Resources::class),
        $app->make(PermissionRegistry::class),
        $this->root.'/app',
        $this->root.'/database/migrations',
        $this->root.'/lang',
        $this->root.'/config/hata.php',
    ));
});

afterEach(function () {
    File::deleteDirectory($this->root);
    Schema::dropIfExists('equipment');
    Schema::dropIfExists('make_resource_probes');
    Schema::dropIfExists('make_resource_date_probes');
    Schema::dropIfExists('make_resource_visits');
});

/** Classes of the same name come from a new temp folder in every test, and a class loads once. */
function loadGeneratedResourceFile(string $file, string $class): void
{
    if (! class_exists($class, false)) {
        require $file;
    }
}

/** @return array<string, string> */
function makeResourceFiles(string $root): array
{
    $files = [];

    foreach (File::allFiles($root) as $file) {
        $files[$file->getRelativePathname()] = $file->getContents();
    }

    ksort($files);

    return $files;
}

test('with --migration it writes the model, its migration, the resource, its config entry and its lines', function () {
    $this->travelTo('2026-12-08 10:20:30');

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('Resource [equipment] created for the model [App\Models\Equipment].')
        ->assertSuccessful();

    $migration = $this->root.'/database/migrations/2026_12_08_102030_create_equipment_table.php';

    expect(File::get($migration))->toContain("Schema::create('equipment', function (Blueprint \$table) {")
        ->toContain('$table->id();')
        ->toContain("\$table->string('name');")
        ->toContain('$table->searchable();')
        ->toContain('$table->timestamps();')
        ->and(File::get($this->root.'/app/Models/Equipment.php'))->toContain('namespace App\Models;')->toContain('use Searchable;')
        ->and(File::get($this->root.'/app/Hata/Resources/EquipmentResource.php'))->toContain("TextInput::make('name')->required(),")
        ->toContain("TextColumn::make('name')->searchable()->sortable(),");

    (require $migration)->up();
    loadGeneratedResourceFile($this->root.'/app/Models/Equipment.php', Equipment::class);
    loadGeneratedResourceFile($this->root.'/app/Hata/Resources/EquipmentResource.php', EquipmentResource::class);

    $resource = new EquipmentResource;
    app(Resources::class)->register($resource);

    expect(app(Resources::class)->find('equipment'))->toBe($resource)
        ->and($resource->form())->toEqual([TextInput::make('name')->required()])
        ->and((require $this->root.'/config/hata.php')['resources'])->toBe([EquipmentResource::class])
        ->and(File::get($this->root.'/config/hata.php'))->toContain("use App\Hata\Resources\EquipmentResource;\n")
        ->and(Schema::getColumnListing('equipment'))->toContain('id', 'name', 'search_index', 'created_at', 'updated_at');

    foreach (['en', 'uk'] as $locale) {
        $resources = require "{$this->root}/lang/{$locale}/hata_resources.php";
        $permissions = require "{$this->root}/lang/{$locale}/hata_permissions.php";

        expect($resources['equipment'])->toBe(['label' => 'Equipment', 'plural' => 'Equipment', 'fields' => ['name' => 'Name']])
            ->and($resources['makers'])->toBe((require dirname(__DIR__, 3)."/workbench/lang/{$locale}/hata_resources.php")['makers'])
            ->and($permissions['groups']['equipment'])->toBe('Equipment')
            ->and($permissions['items']['equipment'])->toBe([
                'view' => 'View equipment',
                'create' => 'Create equipment',
                'edit' => 'Edit equipment',
                'delete' => 'Delete equipment',
            ])
            ->and($permissions['items']['makers'])->toBe((require dirname(__DIR__, 3)."/workbench/lang/{$locale}/hata_permissions.php")['items']['makers']);
    }

    app('translator')->getLoader()->addPath($this->root.'/lang');
    app('translator')->setLoaded([]);

    expect($resource->modelLabel())->toBe('Equipment')
        ->and(app(PermissionRegistry::class)->permissionLabel('equipment.delete'))->toBe('Delete equipment');

    $record = new Equipment;
    $record->forceFill(['name' => 'Lathe'])->save();

    expect(Equipment::query()->value('name'))->toBe('Lathe');
});

test('from an existing table it writes a field and a column per plain column and leaves the others out, naming them', function () {
    $this->withoutMockingConsoleOutput();

    expect(Artisan::call('hata:resource', ['name' => 'Gadget', '--model' => Machine::class]))->toBe(0)
        ->and(Artisan::output())->toContain('photo_id (no belongsTo relation photo() on the model)')
        ->toContain('gallery (cast to array)')
        ->not->toContain('search_index');

    $source = File::get($this->root.'/app/Hata/Resources/GadgetResource.php');

    expect($source)->toContain('use Tests\Fixtures\Resources\Machine;')
        ->toContain('public static string $model = Machine::class;')
        ->not->toContain('search_index')
        ->not->toContain("'id'")
        ->not->toContain('created_at');

    loadGeneratedResourceFile($this->root.'/app/Hata/Resources/GadgetResource.php', GadgetResource::class);

    $resource = new GadgetResource;
    app(Resources::class)->register($resource);

    expect(app(Resources::class)->find('gadgets'))->toBe($resource)
        ->and($resource->form())->toEqual([
            TextInput::make('name')->required(),
            Select::make('maker_id')->relationship('maker', 'name'),
            TextInput::make('model'),
            TextInput::make('power')->integer(),
            Toggle::make('featured'),
            Textarea::make('body'),
            DatePicker::make('released_on'),
        ])
        ->and(array_map(fn ($column): string => $column->name, $resource->table()))->toBe(['name', 'maker.name', 'model', 'power', 'featured', 'released_on'])
        ->and($resource->table()[0]->isSearchable())->toBeTrue()
        ->and($resource->table()[0]->isSortable())->toBeTrue()
        ->and($resource->table()[2]->isSortable())->toBeFalse();

    expect((require $this->root.'/lang/en/hata_resources.php')['gadgets'])->toBe([
        'label' => 'Gadget',
        'plural' => 'Gadgets',
        'fields' => [
            'name' => 'Name',
            'maker' => 'Maker',
            'model' => 'Model',
            'power' => 'Power',
            'featured' => 'Featured',
            'body' => 'Body',
            'released_on' => 'Released on',
        ],
    ]);
});

test('it reads a model on a connection the model sets up itself, and a related model on a connection it builds', function () {
    $this->withoutMockingConsoleOutput();
    config(['database.connections.'.Office::CONNECTION => null]);

    expect(Artisan::call('hata:resource', ['name' => 'Branch', '--model' => Office::class]))->toBe(0);

    $source = File::get($this->root.'/app/Hata/Resources/BranchResource.php');

    expect($source)->toContain("TextInput::make('city')->required()")
        ->toContain("TextInput::make('address')->required()")
        ->toContain("TextInput::make('phone')->required()");

    // the region's connection is built by its own getConnection() and is never named in the config, so only the
    // model's connection object finds the related table, not a connection looked up by the model's connection name
    Schema::create('make_resource_visits', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('region_id');
    });

    expect(Artisan::call('hata:resource', ['name' => 'Visit', '--model' => '\\'.MakeResourceVisitModel::class]))->toBe(0)
        ->and(File::get($this->root.'/app/Hata/Resources/VisitResource.php'))->toContain("Select::make('region_id')->relationship('region', 'title')->required()")
        ->toContain("TextColumn::make('region.title')");
});

test('a *_id column named like a method of Model itself is never called, and is left out and named; a uuid, ulid or enum is text', function () {
    Schema::create('make_resource_probes', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->unsignedBigInteger('touch_id')->nullable();
        $table->unsignedBigInteger('push_id')->nullable();
        $table->uuid('code')->nullable();
        $table->ulid('reference')->nullable();
        $table->enum('status', ['draft', 'done'])->nullable();
        $table->timestamps();
    });

    $this->withoutMockingConsoleOutput();

    expect(Artisan::call('hata:resource', ['name' => 'Probe', '--model' => '\\MakeResourceProbeModel']))->toBe(0)
        ->and(Artisan::output())->toContain('touch_id (no belongsTo relation touch() on the model)')
        ->toContain('push_id (no belongsTo relation push() on the model)')
        ->and(MakeResourceProbeModel::query()->count())->toBe(0)
        ->and(File::get($this->root.'/app/Hata/Resources/ProbeResource.php'))->not->toContain('touch')->not->toContain('push')
        ->toContain("TextInput::make('code'),")
        ->toContain("TextInput::make('reference'),")
        ->toContain("TextInput::make('status'),");
});

test('a date-time column or cast is left out and named, a date stays a DatePicker, a whole number accepts only integers', function () {
    Schema::create('make_resource_date_probes', function (Blueprint $table) {
        $table->id();
        $table->string('name')->nullable();
        $table->dateTime('happened_at')->nullable();
        $table->timestamp('logged_at')->nullable();
        $table->timestampTz('noted_at')->nullable();
        $table->string('checked')->nullable();
        $table->string('seen')->nullable();
        $table->string('stamped')->nullable();
        $table->string('due')->nullable();
        $table->date('due_on')->nullable();
        $table->integer('count')->nullable();
        $table->bigInteger('views')->nullable();
        $table->decimal('price', 8, 2)->nullable();
        $table->string('rank')->nullable();
        $table->integer('ratio')->nullable();
        $table->timestamps();
    });

    $this->withoutMockingConsoleOutput();

    expect(Artisan::call('hata:resource', ['name' => 'DateProbe', '--model' => '\\MakeResourceDateProbeModel']))->toBe(0);

    $output = Artisan::output();

    foreach (['happened_at', 'logged_at', 'noted_at', 'checked', 'seen', 'stamped'] as $column) {
        expect($output)->toContain("{$column} (no date-time field yet, left out of the form)");
    }

    expect(File::get($this->root.'/app/Hata/Resources/DateProbeResource.php'))
        ->not->toContain("'happened_at'")->not->toContain("'logged_at'")->not->toContain("'noted_at'")
        ->not->toContain("'checked'")->not->toContain("'seen'")->not->toContain("'stamped'")
        ->toContain("DatePicker::make('due'),")
        ->toContain("DatePicker::make('due_on'),")
        ->toContain("TextInput::make('count')->integer(),")
        ->toContain("TextInput::make('views')->integer(),")
        ->toContain("TextInput::make('price')->numeric(),")
        ->toContain("TextInput::make('rank')->integer(),")
        ->toContain("TextInput::make('ratio')->numeric(),");
});

test('a model of the default namespace is named without it, and a name of several words gives a kebab key', function () {
    $this->artisan('hata:resource', ['name' => 'QuoteRequest', '--migration' => true])->assertSuccessful();

    expect(File::exists($this->root.'/app/Hata/Resources/QuoteRequestResource.php'))->toBeTrue()
        ->and(File::glob($this->root.'/database/migrations/*_create_quote_requests_table.php'))->toHaveCount(1)
        ->and((require $this->root.'/lang/uk/hata_resources.php')['quote-requests'])->toMatchArray(['label' => 'Quote request', 'plural' => 'Quote requests'])
        ->and((require $this->root.'/lang/uk/hata_permissions.php')['items']['quote-requests']['view'])->toBe('View quote requests');
});

test('it refuses an unusable resource and changes nothing', function (array $arguments, string $message, ?Closure $prepare = null) {
    $prepare?->call($this);
    $before = makeResourceFiles($this->root);

    $this->artisan('hata:resource', $arguments)
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(makeResourceFiles($this->root))->toBe($before);
})->with([
    'a name that is no class name' => [['name' => '123'], 'cannot be a class name'],
    'a key another resource has' => [['name' => 'Maker', '--migration' => true], 'The resource [makers] is already registered.'],
    'the key of Hata\'s own users resource' => [['name' => 'User', '--migration' => true], 'The key [users] is Hata\'s own resource'],
    'the key of Hata\'s own roles resource' => [['name' => 'Role', '--migration' => true], 'The key [roles] is Hata\'s own resource'],
    'a key that is a permission group' => [['name' => 'Setting', '--migration' => true], 'The key [settings] is already a permission group'],
    'the key of Hata\'s All blocks' => [['name' => 'Block', '--migration' => true], 'The key [blocks] is Hata\'s own: All blocks'],
    'an existing class file' => [['name' => 'Equipment', '--migration' => true], 'already exists', function () {
        File::ensureDirectoryExists($this->root.'/app/Hata/Resources');
        File::put($this->root.'/app/Hata/Resources/EquipmentResource.php', '<?php // mine');
    }],
    'a model that does not exist' => [['name' => 'Widget'], 'The model [App\Models\Widget] does not exist.'],
    'a model whose table does not exist' => [['name' => 'Gadget', '--model' => '\MakeResourceTablelessModel'], 'The table [nowhere] of the model [MakeResourceTablelessModel] does not exist.'],
    '--model with --migration' => [['name' => 'Gadget', '--model' => Machine::class, '--migration' => true], 'leave out --model'],
    'a model file with --migration' => [['name' => 'Equipment', '--migration' => true], 'The model [App\Models\Equipment] already exists.', function () {
        File::put($this->root.'/app/Models/Equipment.php', '<?php // mine');
    }],
    'a table that exists with --migration' => [['name' => 'FixtureMaker', '--migration' => true], 'The table [fixture_makers] already exists.'],
    'a migration of the table with --migration' => [['name' => 'Equipment', '--migration' => true], 'A migration that creates the table [equipment] already exists', function () {
        File::ensureDirectoryExists($this->root.'/database/migrations');
        File::put($this->root.'/database/migrations/2026_01_01_000000_create_equipment_table.php', '<?php // mine');
    }],
]);

test('it refuses to run while the config is cached', function () {
    $this->app->instance('config_loaded_from_cache', true);
    $before = makeResourceFiles($this->root);

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('The config is cached')
        ->assertFailed();

    expect(makeResourceFiles($this->root))->toBe($before);
});

test('a second run for the same name is refused and changes nothing', function () {
    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])->assertSuccessful();
    $before = makeResourceFiles($this->root);

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(makeResourceFiles($this->root))->toBe($before);
});

test('a failure at the language files puts the config back and removes what it wrote', function () {
    $before = makeResourceFiles($this->root);
    chmod($this->root.'/lang/uk/hata_permissions.php', 0444);

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('Nothing was changed')
        ->assertFailed();

    chmod($this->root.'/lang/uk/hata_permissions.php', 0644);

    expect(makeResourceFiles($this->root))->toBe($before)
        ->and(File::exists($this->root.'/app/Hata/Resources/EquipmentResource.php'))->toBeFalse()
        ->and(File::exists($this->root.'/app/Models/Equipment.php'))->toBeFalse()
        ->and(File::glob($this->root.'/database/migrations/*'))->toBe([]);
})->skip(fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root may write a read-only file');

test('its last line names hata:permissions-sync', function () {
    $this->withoutMockingConsoleOutput();

    expect(Artisan::call('hata:resource', ['name' => 'Equipment', '--migration' => true]))->toBe(0);

    $lines = array_values(array_filter(array_map(trim(...), explode("\n", Artisan::output()))));

    expect(end($lines))->toContain('php artisan hata:permissions-sync');
});

test('it publishes the hata config first when the site has none, keeping its defaults', function () {
    File::delete($this->root.'/config/hata.php');

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('published')
        ->assertSuccessful();

    $published = require $this->root.'/config/hata.php';

    expect($published['resources'])->toBe(['App\Hata\Resources\EquipmentResource'])
        ->and(HataConfig::merge(HataConfig::defaults(), $published)['resources'])->toBe(['App\Hata\Resources\EquipmentResource'])
        ->and($published['content']['types'])->toBe((require Hata::path('config/hata.php'))['content']['types']);
});

test('it adds to a list of resources the site already has', function () {
    File::put($this->root.'/config/hata.php', str_replace(
        "    'resources' => [],\n",
        "    'resources' => [\n        MakerResource::class,\n    ],\n",
        str_replace("<?php\n\n", "<?php\n\nuse Tests\\Fixtures\\Resources\\MakerResource;\n", File::get($this->root.'/config/hata.php')),
    ));

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])->assertSuccessful();

    expect((require $this->root.'/config/hata.php')['resources'])->toBe([MakerResource::class, 'App\Hata\Resources\EquipmentResource']);
});

test('it writes the language files when the site has none', function () {
    File::deleteDirectory($this->root.'/lang');

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])->assertSuccessful();

    foreach (array_keys(config('hata.panel.interface_locales')) as $locale) {
        expect((require "{$this->root}/lang/{$locale}/hata_resources.php")['equipment']['plural'])->toBe('Equipment')
            ->and((require "{$this->root}/lang/{$locale}/hata_permissions.php")['groups']['equipment'])->toBe('Equipment')
            ->and((require "{$this->root}/lang/{$locale}/hata_permissions.php")['items']['equipment']['edit'])->toBe('Edit equipment');
    }
});

test('a file it created is listed once, as created or published, never as updated too', function () {
    $this->withoutMockingConsoleOutput();
    File::delete($this->root.'/config/hata.php');
    File::deleteDirectory($this->root.'/lang');

    expect(Artisan::call('hata:resource', ['name' => 'Equipment', '--migration' => true]))->toBe(0);

    $output = Artisan::output();

    expect($output)->toContain('published')
        ->and(preg_match_all('#/hata_resources\\.php[ .]+created#', $output))->toBe(2)
        ->and($output)->not->toContain('updated');
});

test('it leaves a file of another shape alone and prints its lines to add by hand', function () {
    File::put($this->root.'/lang/uk/hata_resources.php', "<?php\n\nreturn ['makers' => ['label' => 'Виробник']];\n");

    $this->artisan('hata:resource', ['name' => 'Equipment', '--migration' => true])
        ->expectsOutputToContain('Add these lines by hand')
        ->expectsOutputToContain("'plural' => 'Equipment',")
        ->assertSuccessful();

    expect(File::get($this->root.'/lang/uk/hata_resources.php'))->toBe("<?php\n\nreturn ['makers' => ['label' => 'Виробник']];\n")
        ->and((require $this->root.'/lang/en/hata_resources.php'))->toHaveKey('equipment');
});

test('Laravel\'s own make:resource stays Laravel\'s', function () {
    $commands = Artisan::all();

    expect($commands['make:resource'])->toBeInstanceOf(ResourceMakeCommand::class)
        ->and($commands['hata:resource'])->toBeInstanceOf(MakeResource::class);
});

/**
 * A model whose table was never created.
 */
class MakeResourceTablelessModel extends Model
{
    protected $table = 'nowhere';
}

/**
 * A model whose text columns are cast to dates, dates with a time and numbers.
 */
class MakeResourceDateProbeModel extends Model
{
    protected $table = 'make_resource_date_probes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'checked' => 'datetime',
            'seen' => 'immutable_datetime',
            'stamped' => 'timestamp',
            'due' => 'immutable_date',
            'rank' => 'integer',
            'ratio' => 'decimal:2',
        ];
    }
}

/**
 * A model whose `*_id` columns are named like methods of `Model` that write a row.
 */
class MakeResourceProbeModel extends Model
{
    protected $table = 'make_resource_probes';
}

/**
 * A model of the default connection that belongs to a model on a connection the related model builds itself.
 */
class MakeResourceVisitModel extends Model
{
    protected $table = 'make_resource_visits';

    /**
     * @return BelongsToRelation<MakeResourceRegionModel, $this>
     */
    public function region(): BelongsToRelation
    {
        return $this->belongsTo(MakeResourceRegionModel::class, 'region_id');
    }
}

/**
 * A model whose connection (named `make_resource_regions`, which no config holds) is an in-memory SQLite connection
 * its getConnection() builds on demand, with its table made.
 */
class MakeResourceRegionModel extends Model
{
    protected $connection = 'make_resource_regions';

    protected $table = 'regions';

    private static ?Connection $built = null;

    /**
     * @return Connection
     */
    public function getConnection()
    {
        if (self::$built === null) {
            /** @var Connection $connection */
            $connection = DB::build(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'name' => 'make_resource_regions_built']);
            $connection->getSchemaBuilder()->create('regions', function (Blueprint $table) {
                $table->id();
                $table->integer('rank');
                $table->string('title');
            });
            self::$built = $connection;
        }

        return self::$built;
    }
}
