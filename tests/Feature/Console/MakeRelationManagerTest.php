<?php

use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * `hata:relation-manager` writes into a temporary site's app folder: the manager beside its resource and the resource's
 * `getRelations()`. A resource whose class is loaded (required here) has its model's relation checked as well.
 */
beforeEach(function () {
    $this->originalBase = $this->app->basePath();
    $this->originalApp = $this->app->path();
    $this->root = sys_get_temp_dir().'/make-relation-manager-'.Str::random(12);
    File::ensureDirectoryExists($this->root.'/app/Hata/Resources');
    File::put($this->root.'/composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');

    $this->app->setBasePath($this->root);
    $this->app->useAppPath($this->root.'/app');
});

afterEach(function () {
    $this->app->setBasePath($this->originalBase);
    $this->app->useAppPath($this->originalApp);
    File::deleteDirectory($this->root);
});

/**
 * Writes a resource class over the fixture `Machine` into the temporary site, with `$relations` as the body of its
 * `getRelations()` (none: no such method); a random class name so each test may load its own.
 */
function relationManagerResource(string $root, ?string $relations = null, bool $load = false): string
{
    $class = 'Rig'.Str::random(8).'Resource';
    $method = $relations === null ? '' : <<<PHP


            public function getRelations(): array
            {
        {$relations}
            }
        PHP;

    File::put($root."/app/Hata/Resources/{$class}.php", <<<PHP
        <?php

        namespace App\\Hata\\Resources;

        use Hata\\Resources\\Resource;
        use Tests\\Fixtures\\Resources\\Machine;

        class {$class} extends Resource
        {
            public static string \$model = Machine::class;

            public function form(): array
            {
                return [];
            }

            public function table(): array
            {
                return [];
            }{$method}
        }

        PHP);

    if ($load) {
        require $root."/app/Hata/Resources/{$class}.php";
    }

    return $class;
}

it('writes the manager beside its resource and adds a getRelations() listing it', function () {
    $resource = relationManagerResource($this->root);

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts'])
        ->expectsOutputToContain("Relation manager [parts] created for [{$resource}].")
        ->assertSuccessful();

    $file = $this->root."/app/Hata/Resources/{$resource}/RelationManagers/PartsRelationManager.php";
    $source = File::get($file);

    expect($source)->toContain("namespace App\\Hata\\Resources\\{$resource}\\RelationManagers;")
        ->toContain('class PartsRelationManager extends RelationManager')
        ->toContain("protected static string \$relationship = 'parts';")
        ->not->toContain('function form()')
        ->not->toContain('function pivotForm()');

    $resourceSource = File::get($this->root."/app/Hata/Resources/{$resource}.php");

    expect($resourceSource)->toContain("use App\\Hata\\Resources\\{$resource}\\RelationManagers\\PartsRelationManager;\n")
        ->toContain("    public function getRelations(): array\n    {\n        return [\n            PartsRelationManager::class,\n        ];\n    }\n}\n");

    require $this->root."/app/Hata/Resources/{$resource}.php";
    require $file;

    $fqcn = "App\\Hata\\Resources\\{$resource}";
    $manager = "App\\Hata\\Resources\\{$resource}\\RelationManagers\\PartsRelationManager";

    expect((new $fqcn)->getRelations())->toBe([$manager])
        ->and(is_subclass_of($manager, RelationManager::class))->toBeTrue()
        ->and($manager::getRelationshipName())->toBe('parts');
});

it('adds the manager to an existing list, after the managers already there, and to an empty one', function () {
    $listed = relationManagerResource($this->root, "        return [\n            \\App\\Other\\SpecsRelationManager::class,\n        ];");

    $this->artisan('hata:relation-manager', ['resource' => $listed, 'relationship' => 'documents'])->assertSuccessful();

    expect(File::get($this->root."/app/Hata/Resources/{$listed}.php"))
        ->toContain("        return [\n            \\App\\Other\\SpecsRelationManager::class,\n            DocumentsRelationManager::class,\n        ];");

    $empty = relationManagerResource($this->root, '        return [];');

    $this->artisan('hata:relation-manager', ['resource' => Str::beforeLast($empty, 'Resource'), 'relationship' => 'parts'])->assertSuccessful();

    expect(File::get($this->root."/app/Hata/Resources/{$empty}.php"))
        ->toContain("        return [\n            PartsRelationManager::class,\n        ];");
});

it('scaffolds a pivot form with --attach and an own form and table with --form', function () {
    $resource = relationManagerResource($this->root);

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'tags', '--attach' => true])->assertSuccessful();
    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'documents', '--form' => true])->assertSuccessful();

    $folder = $this->root."/app/Hata/Resources/{$resource}/RelationManagers";

    expect(File::get($folder.'/TagsRelationManager.php'))->toContain('public function pivotForm(): array')
        ->not->toContain('public function form(): array')
        ->and(File::get($folder.'/DocumentsRelationManager.php'))->toContain('public function form(): array')
        ->toContain('public function table(): array')
        ->toContain("TextInput::make('name')->required(),")
        ->not->toContain('pivotForm');

    require $folder.'/TagsRelationManager.php';
    require $folder.'/DocumentsRelationManager.php';

    $tags = "App\\Hata\\Resources\\{$resource}\\RelationManagers\\TagsRelationManager";
    $documents = "App\\Hata\\Resources\\{$resource}\\RelationManagers\\DocumentsRelationManager";

    expect((new $tags)->pivotForm())->toBe([])
        ->and($documents::declaresForm())->toBeTrue()
        ->and(File::get($this->root."/app/Hata/Resources/{$resource}.php"))
        ->toContain("            TagsRelationManager::class,\n            DocumentsRelationManager::class,\n");
});

it('refuses an existing manager without --force, and with it rewrites the class without listing it twice', function () {
    $resource = relationManagerResource($this->root);
    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts'])->assertSuccessful();
    $file = $this->root."/app/Hata/Resources/{$resource}/RelationManagers/PartsRelationManager.php";
    File::put($file, '<?php // changed');

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    expect(File::get($file))->toBe('<?php // changed');

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts', '--force' => true])->assertSuccessful();

    expect(File::get($file))->toContain('class PartsRelationManager')
        ->and(substr_count(File::get($this->root."/app/Hata/Resources/{$resource}.php"), 'PartsRelationManager::class'))->toBe(1);
});

it('refuses an unknown resource and a relationship that is no method name', function () {
    $this->artisan('hata:relation-manager', ['resource' => 'Nothing', 'relationship' => 'parts'])
        ->expectsOutputToContain('app/Hata/Resources/NothingResource.php does not exist')
        ->assertFailed();

    $resource = relationManagerResource($this->root);

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'spare-parts'])
        ->expectsOutputToContain('is not a relation method')
        ->assertFailed();

    expect(File::isDirectory($this->root."/app/Hata/Resources/{$resource}"))->toBeFalse();
});

it('checks the relation on a loaded resource\'s model: it exists, a manager takes it, and --attach is many-to-many', function () {
    $resource = relationManagerResource($this->root, load: true);

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'wheels'])
        ->expectsOutputToContain('has no relation [wheels]')
        ->assertFailed();

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'maker'])
        ->expectsOutputToContain('a relation manager does not take')
        ->assertFailed();

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts', '--attach' => true])
        ->expectsOutputToContain('--attach is for a many-to-many relation')
        ->assertFailed();

    expect(File::isDirectory($this->root."/app/Hata/Resources/{$resource}"))->toBeFalse();

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'tags', '--attach' => true])->assertSuccessful();
});

it('leaves a getRelations() it cannot read alone and prints the line to add', function () {
    $resource = relationManagerResource($this->root, '        return array_merge(parent::getRelations(), []);');
    $before = File::get($this->root."/app/Hata/Resources/{$resource}.php");

    $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'parts'])
        ->expectsOutputToContain('Hata did not edit')
        ->expectsOutputToContain("\\App\\Hata\\Resources\\{$resource}\\RelationManagers\\PartsRelationManager::class")
        ->assertSuccessful();

    expect(File::get($this->root."/app/Hata/Resources/{$resource}.php"))->toBe($before);
});

it('checks the relation of a resource it loads through the autoloader, without the class loaded first', function () {
    $resource = relationManagerResource($this->root);
    $root = $this->root;
    $autoload = function (string $class) use ($root): void {
        $file = $root.'/app/'.str_replace('\\', '/', substr($class, strlen('App\\'))).'.php';

        if (str_starts_with($class, 'App\\Hata\\Resources\\') && is_file($file)) {
            require $file;
        }
    };
    spl_autoload_register($autoload);

    try {
        expect(class_exists("App\\Hata\\Resources\\{$resource}", false))->toBeFalse();

        $this->artisan('hata:relation-manager', ['resource' => $resource, 'relationship' => 'wheels'])
            ->expectsOutputToContain('has no relation [wheels]')
            ->assertFailed();
    } finally {
        spl_autoload_unregister($autoload);
    }
});
