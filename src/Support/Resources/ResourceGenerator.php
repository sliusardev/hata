<?php

namespace Hata\Support\Resources;

use Hata\Content\BlocksResource;
use Hata\Hata;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Install\ConfigFileEdits;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Writes a new resource into the site (`hata:resource`): its class (`app/Hata/Resources/<Name>Resource.php`), its entry in
 * the site's `config/hata.php` → `resources` (the file is published first when the site has none), and its lines in
 * the site's `lang/<locale>/hata_resources.php` (label, plural, a label per field) and `hata_permissions.php` (the group and
 * its four actions) for every interface language, English text in each, to be translated; a missing file is created.
 *
 * With an existing table the form and the list are filled from its columns, read through the `Schema` facade and the
 * model's casts, so the result is the same on SQLite, MySQL and PostgreSQL: a field and a column per plain column by
 * its type, a relationship `Select` per `*_id` column whose model has the matching relation, the key, the timestamps and
 * `search_index` left out, and every other column left out and named. With a migration it writes the model (with
 * `Searchable`) and a migration of the table instead, and the resource edits its name.
 *
 * The config and language files are edited by `ConfigFileEdits`; a file of another shape is left alone and its lines
 * are returned to be added by hand. Everything written is undone when a step fails.
 */
class ResourceGenerator
{
    private const string RESOURCES_NAMESPACE = 'App\\Hata\\Resources';

    private const string MODELS_NAMESPACE = 'App\\Models';

    /**
     * The field classes the generator writes, by kind.
     */
    private const array FIELD_CLASSES = [
        'text' => 'Hata\\Forms\\Components\\TextInput',
        'textarea' => 'Hata\\Forms\\Components\\Textarea',
        'number' => 'Hata\\Forms\\Components\\TextInput',
        'integer' => 'Hata\\Forms\\Components\\TextInput',
        'toggle' => 'Hata\\Forms\\Components\\Toggle',
        'date' => 'Hata\\Forms\\Components\\DatePicker',
        'belongs-to' => 'Hata\\Forms\\Components\\Select',
    ];

    /**
     * The database types of each kind, as `Schema::getColumns()` names them (`type_name`) on SQLite, MySQL and
     * PostgreSQL. A boolean is `tinyint(1)` on SQLite and MySQL (read from the full `type`), `bool` on PostgreSQL. An
     * enum, a UUID and a ULID are text, as SQLite stores them; a JSON column without a cast is text on SQLite (which
     * has no JSON type) and is left out on MySQL and PostgreSQL. A whole number is a `TextInput` that is `integer()`, any
     * other number one that is `numeric()`; a date with a time has no field yet and is left out (a date-only field would drop its time).
     */
    private const array COLUMN_TYPES = [
        'text' => ['varchar', 'char', 'bpchar', 'character', 'character varying', 'nvarchar', 'nchar', 'enum', 'uuid', 'ulid'],
        'textarea' => ['text', 'tinytext', 'mediumtext', 'longtext'],
        'integer' => ['integer', 'int', 'int2', 'int4', 'int8', 'smallint', 'mediumint', 'bigint', 'tinyint'],
        'number' => ['decimal', 'numeric', 'float', 'float4', 'float8', 'double', 'double precision', 'real'],
        'toggle' => ['bool', 'boolean'],
        'date' => ['date'],
        'datetime' => ['datetime', 'timestamp', 'timestamptz'],
    ];

    /**
     * Why a date-time column is left out, as the command prints it.
     */
    private const string NO_DATETIME_FIELD = 'no date-time field yet, left out of the form';

    /**
     * Casts that keep the column's own type; any other cast (an array, JSON, an enum, a class) leaves the column out.
     */
    private const array PLAIN_CASTS = ['int', 'integer', 'real', 'float', 'double', 'decimal', 'string', 'bool', 'boolean', 'date', 'datetime', 'immutable_date', 'immutable_datetime', 'timestamp'];

    private readonly string $appPath;

    private readonly string $migrationsPath;

    private readonly string $langPath;

    private readonly string $configFile;

    private readonly ConfigFileEdits $files;

    public function __construct(
        private readonly Resources $resources,
        private readonly PermissionRegistry $permissions,
        ?string $appPath = null,
        ?string $migrationsPath = null,
        ?string $langPath = null,
        ?string $configFile = null,
    ) {
        $this->appPath = $appPath ?? app_path();
        $this->migrationsPath = $migrationsPath ?? database_path('migrations');
        $this->langPath = $langPath ?? lang_path();
        $this->configFile = $configFile ?? config_path('hata.php');
        $this->files = new ConfigFileEdits;
    }

    /**
     * @param  string  $name  The model's name, such as `Equipment` or `QuoteRequest` (a trailing `Resource` is dropped).
     * @param  string|null  $model  The model class; `App\Models\<Name>` by default, and a name without a backslash is in `App\Models`.
     * @param  bool  $withMigration  Write the model `App\Models\<Name>` and a migration of its table too.
     *
     * @throws InvalidArgumentException when the name is unusable, the class file or the key is taken, the model or its
     *                                  table is missing (without a migration), or the model, its table or a migration
     *                                  of it exists already (with one)
     */
    public function generate(string $name, ?string $model = null, bool $withMigration = false): GeneratedResource
    {
        $studly = Str::studly(preg_replace('/Resource\z/', '', trim($name)) ?? '');

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $studly) !== 1) {
            throw new InvalidArgumentException("The name [{$name}] cannot be a class name. Use the model's name, such as Equipment.");
        }

        $class = $studly.'Resource';
        $classFile = $this->appPath.'/Hata/Resources/'.$class.'.php';
        $key = Str::kebab(Str::pluralStudly($studly));

        $this->assertUsable($key, $classFile);

        if ($withMigration) {
            if ($model !== null) {
                throw new InvalidArgumentException('--migration writes the model '.self::MODELS_NAMESPACE."\\{$studly}: leave out --model.");
            }

            $model = self::MODELS_NAMESPACE.'\\'.$studly;
            $table = Str::snake(Str::pluralStudly($studly));
            $new = [
                'model' => $this->appPath.'/Models/'.$studly.'.php',
                'migration' => $this->migrationsPath.'/'.Date::now()->format('Y_m_d_His')."_create_{$table}_table.php",
                'table' => $table,
            ];

            $this->assertNewModel($model, $new['model'], $table);
            $fields = [['kind' => 'text', 'name' => 'name', 'required' => true, 'display' => null]];
            $searchable = true;
            $skipped = [];
        } else {
            $model = $this->modelClass($model ?? $studly);
            $new = null;

            [$fields, $skipped] = $this->fieldsOf($model);
            $searchable = in_array(Searchable::class, class_uses_recursive($model), true);
        }

        $label = Str::ucfirst(Str::lower(Str::snake($studly, ' ')));
        $plural = Str::plural($label);
        $edits = $this->edits($key, self::RESOURCES_NAMESPACE.'\\'.$class, $label, $plural, $fields);

        $originals = [];
        $created = [];
        $updated = [];
        $manual = [];

        try {
            $this->files->ensureFiles($edits, $this->configFile, ['hata_permissions.php' => ['groups', 'items']], $created);
            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, $this->classSource($class, $model, $fields, $searchable));

            if ($new !== null) {
                File::ensureDirectoryExists(dirname($new['model']));
                File::put($new['model'], $this->modelSource($studly));
                $created[] = $new['model'];

                File::ensureDirectoryExists($this->migrationsPath);
                File::put($new['migration'], $this->migrationSource($new['table']));
                $created[] = $new['migration'];
            }

            foreach ($edits as $edit) {
                if ($this->files->apply($edit, $originals)) {
                    $updated[] = $edit['file'];
                } else {
                    $manual[] = ['file' => $edit['file'], 'lines' => $edit['lines']];
                }
            }
        } catch (Throwable $exception) {
            foreach ($originals as $file => $original) {
                @file_put_contents($file, $original);
            }

            File::delete($classFile);

            foreach ($created as $file) {
                File::delete($file);
            }

            throw $exception;
        }

        /** @var class-string $fqcn */
        $fqcn = self::RESOURCES_NAMESPACE.'\\'.$class;

        return new GeneratedResource($key, $fqcn, $classFile, $model, $created, $updated, $manual, $skipped);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertUsable(string $key, string $classFile): void
    {
        if (File::exists($classFile)) {
            throw new InvalidArgumentException("The file [{$classFile}] already exists.");
        }

        if (($refusal = BlocksResource::keyRefusal($key, 'resource')) !== null) {
            throw new InvalidArgumentException($refusal.' Name the resource after another model.');
        }

        $existing = $this->resources->all()[$key] ?? null;

        if ($existing !== null && $existing->kind() === ResourceKind::Core) {
            throw new InvalidArgumentException("The key [{$key}] is Hata's own resource: change it with a subclass of ".$existing::class.' named in config/hata.php.');
        }

        if ($existing !== null) {
            throw new InvalidArgumentException("The resource [{$key}] is already registered.");
        }

        if (array_key_exists($key, $this->permissions->groups())) {
            throw new InvalidArgumentException("The key [{$key}] is already a permission group; the resource would share its permissions.");
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertNewModel(string $model, string $modelFile, string $table): void
    {
        if (File::exists($modelFile)) {
            throw new InvalidArgumentException("The model [{$model}] already exists. Leave out --migration to build the resource from its table.");
        }

        if (Schema::hasTable($table)) {
            throw new InvalidArgumentException("The table [{$table}] already exists. Leave out --migration and give its model with --model.");
        }

        if (File::glob($this->migrationsPath."/*_create_{$table}_table.php") !== []) {
            throw new InvalidArgumentException("A migration that creates the table [{$table}] already exists in {$this->migrationsPath}.");
        }
    }

    /**
     * The model class, checked: an Eloquent model whose table exists.
     *
     * @return class-string<Model>
     *
     * @throws InvalidArgumentException
     */
    private function modelClass(string $model): string
    {
        $model = str_contains($model, '\\') ? ltrim($model, '\\') : self::MODELS_NAMESPACE.'\\'.$model;

        if (! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("The model [{$model}] does not exist. Give it with --model, or write it and its table with --migration.");
        }

        $instance = new $model;

        if (! $instance->getConnection()->getSchemaBuilder()->hasTable($instance->getTable())) {
            throw new InvalidArgumentException("The table [{$instance->getTable()}] of the model [{$model}] does not exist. Run its migration first.");
        }

        return $model;
    }

    /**
     * The fields of the model's table, in the table's order, and the columns left out with the reason.
     *
     * @param  class-string<Model>  $model
     * @return array{0: list<array{kind: string, name: string, column?: string, required: bool, display: string|null}>, 1: array<string, string>}
     */
    private function fieldsOf(string $model): array
    {
        $instance = new $model;
        $ignored = [$instance->getKeyName(), $instance->getCreatedAtColumn(), $instance->getUpdatedAtColumn(), 'search_index'];
        $casts = $instance->getCasts();
        $fields = [];
        $skipped = [];

        foreach ($instance->getConnection()->getSchemaBuilder()->getColumns($instance->getTable()) as $column) {
            $name = $column['name'];

            if (in_array($name, $ignored, true)) {
                continue;
            }

            $required = ! $column['nullable'] && $column['default'] === null;

            if (str_ends_with($name, '_id')) {
                $relation = Str::camel(substr($name, 0, -3));
                $display = $this->relationDisplay($instance, $relation, $name);

                if ($display === null) {
                    $skipped[$name] = "no belongsTo relation {$relation}() on the model";
                } else {
                    $fields[] = ['kind' => 'belongs-to', 'name' => $relation, 'column' => $name, 'required' => $required, 'display' => $display];
                }

                continue;
            }

            $cast = isset($casts[$name]) ? Str::lower(Str::before((string) $casts[$name], ':')) : null;

            if ($cast !== null && ! in_array($cast, self::PLAIN_CASTS, true)) {
                $skipped[$name] = "cast to {$casts[$name]}";

                continue;
            }

            $kind = match (true) {
                in_array($cast, ['bool', 'boolean'], true) => 'toggle',
                in_array($cast, ['date', 'immutable_date'], true) => 'date',
                in_array($cast, ['datetime', 'immutable_datetime', 'timestamp'], true) => 'datetime',
                in_array($cast, ['int', 'integer'], true) => 'integer',
                in_array($cast, ['real', 'float', 'double', 'decimal'], true) => 'number',
                default => $this->kindOf($column['type_name'], $column['type']),
            };

            if ($kind === 'datetime') {
                $skipped[$name] = self::NO_DATETIME_FIELD;

                continue;
            }

            if ($kind === null) {
                $skipped[$name] = "type {$column['type']}";

                continue;
            }

            $fields[] = ['kind' => $kind, 'name' => $name, 'required' => $required && $kind !== 'toggle', 'display' => null];
        }

        return [$fields, $skipped];
    }

    private function kindOf(string $typeName, string $type): ?string
    {
        if (Str::lower($type) === 'tinyint(1)') {
            return 'toggle';
        }

        foreach (self::COLUMN_TYPES as $kind => $types) {
            if (in_array(Str::lower($typeName), $types, true)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Whether the method may be called to see if it is a relation: a public, non-static method without required
     * parameters, declared by the model's own classes (below `Model`, outside the framework), whose declared return
     * type, if any, can be a `BelongsTo` relation. So a column such as `touch_id` or `push_id` never calls `Model::touch()` or
     * `push()`, which would write a row.
     */
    private function mayBeRelation(Model $model, string $method): bool
    {
        if (! method_exists($model, $method)) {
            return false;
        }

        $reflection = new ReflectionMethod($model, $method);
        $declaring = $reflection->getDeclaringClass()->getName();

        if (! $reflection->isPublic() || $reflection->isStatic() || $reflection->getNumberOfRequiredParameters() > 0
            || ! is_subclass_of($declaring, Model::class) || str_starts_with($declaring, 'Illuminate\\')) {
            return false;
        }

        $type = $reflection->getReturnType();

        return ! $type instanceof ReflectionNamedType || (! $type->isBuiltin() && is_a($type->getName(), BelongsTo::class, true));
    }

    /**
     * The related column that names a record of the `belongsTo` relation set by the column (`name`, else `title`, else
     * the first string column of the related table, else its key), or null when the model has no such relation.
     */
    private function relationDisplay(Model $model, string $relation, string $column): ?string
    {
        if (! $this->mayBeRelation($model, $relation)) {
            return null;
        }

        try {
            $instance = $model->{$relation}();
        } catch (Throwable) {
            return null;
        }

        if (! $instance instanceof BelongsTo || $instance->getForeignKeyName() !== $column) {
            return null;
        }

        $related = $instance->getRelated();
        $columns = $related->getConnection()->getSchemaBuilder()->getColumns($related->getTable());
        $names = array_column($columns, 'name');

        foreach (['name', 'title'] as $preferred) {
            if (in_array($preferred, $names, true)) {
                return $preferred;
            }
        }

        foreach ($columns as $candidate) {
            if ($this->kindOf($candidate['type_name'], $candidate['type']) === 'text') {
                return $candidate['name'];
            }
        }

        return $related->getKeyName();
    }

    /**
     * The edits to the config and language files: where the lines go and how to tell that they arrived.
     *
     * @param  list<array{kind: string, name: string, column?: string, required: bool, display: string|null}>  $fields
     * @return list<array{file: string, lines: string, inserts: list<array{section: string|null, lines: string, parent?: string}>, import: string|null, expect: string, contains: string|null}>
     */
    private function edits(string $key, string $fqcn, string $label, string $plural, array $fields): array
    {
        $configLine = '        '.class_basename($fqcn)."::class,\n";

        $edits = [[
            'file' => $this->configFile,
            'lines' => "use {$fqcn};\n\n'resources' => [\n{$configLine}],\n",
            'inserts' => [['section' => 'resources', 'lines' => $configLine]],
            'import' => $fqcn,
            'expect' => 'resources',
            'contains' => $fqcn,
        ]];

        $resource = $this->resourceLines($key, $label, $plural, $fields);
        $group = '        '.$this->files->pair($key, Str::ucfirst($plural))."\n";
        $items = $this->permissionLines($key, Str::lower($plural));

        foreach (array_keys((array) config('hata.panel.interface_locales')) as $locale) {
            $directory = $this->langPath.'/'.$locale;

            $edits[] = [
                'file' => $directory.'/hata_resources.php',
                'lines' => $resource,
                'inserts' => [['section' => null, 'lines' => $resource]],
                'import' => null,
                'expect' => "{$key}.label",
                'contains' => null,
            ];

            $edits[] = [
                'file' => $directory.'/hata_permissions.php',
                'lines' => "'groups' => [\n{$group}],\n'items' => [\n{$items}],\n",
                'inserts' => [['section' => 'groups', 'lines' => $group], ['section' => 'items', 'lines' => $items]],
                'import' => null,
                'expect' => "items.{$key}.delete",
                'contains' => null,
            ];
        }

        return $edits;
    }

    /**
     * @param  list<array{kind: string, name: string, column?: string, required: bool, display: string|null}>  $fields
     */
    private function resourceLines(string $key, string $label, string $plural, array $fields): string
    {
        $lines = "    '{$key}' => [\n"
            .'        '.$this->files->pair('label', $label)."\n"
            .'        '.$this->files->pair('plural', $plural)."\n"
            ."        'fields' => [\n";

        foreach ($fields as $field) {
            $lines .= '            '.$this->files->pair($field['name'], Str::ucfirst(str_replace('_', ' ', Str::snake($field['name']))))."\n";
        }

        return $lines."        ],\n    ],\n";
    }

    private function permissionLines(string $key, string $plural): string
    {
        return "        '{$key}' => [\n"
            .'            '.$this->files->pair('view', 'View '.$plural)."\n"
            .'            '.$this->files->pair('create', 'Create '.$plural)."\n"
            .'            '.$this->files->pair('edit', 'Edit '.$plural)."\n"
            .'            '.$this->files->pair('delete', 'Delete '.$plural)."\n"
            ."        ],\n";
    }

    /**
     * The resource's class: the form's fields in the table's order and a column for each (a text column only of the
     * list: a long text is left to the form), the first text column sortable, and searchable when the model is.
     *
     * @param  string  $model  the model's class, which `--migration` writes alongside (not loadable yet)
     * @param  list<array{kind: string, name: string, column?: string, required: bool, display: string|null}>  $fields
     */
    private function classSource(string $class, string $model, array $fields, bool $searchable): string
    {
        $imports = [
            'Hata\\Resources\\Resource' => 'Resource',
        ];

        foreach ($fields as $field) {
            $imports[self::FIELD_CLASSES[$field['kind']]] = class_basename(self::FIELD_CLASSES[$field['kind']]);

            if ($field['kind'] !== 'textarea') {
                $columnClass = $field['kind'] === 'toggle' ? 'Hata\\Tables\\Columns\\IconColumn' : 'Hata\\Tables\\Columns\\TextColumn';
                $imports[$columnClass] = class_basename($columnClass);
            }
        }

        $modelName = class_basename($model);
        $modelAlias = in_array($modelName, [...array_values($imports), $class], true) ? $modelName.'Model' : $modelName;
        $lines = array_map(fn (string $import): string => "use {$import};", array_keys($imports));
        $lines[] = 'use '.$model.($modelAlias === $modelName ? '' : " as {$modelAlias}").';';
        usort($lines, fn (string $first, string $second): int => strcasecmp(rtrim($first, ';'), rtrim($second, ';')));

        $form = [];
        $table = [];
        $titled = false;

        foreach ($fields as $field) {
            $fieldClass = class_basename(self::FIELD_CLASSES[$field['kind']]);
            $form[] = match ($field['kind']) {
                'belongs-to' => "{$fieldClass}::make('".($field['column'] ?? $field['name'])."')->relationship('{$field['name']}', '{$field['display']}')",
                default => "{$fieldClass}::make('{$field['name']}')",
            }
            .match ($field['kind']) {
                'integer' => '->integer()',
                'number' => '->numeric()',
                default => '',
            }
            .($field['required'] ? '->required()' : '');

            $table[] = match ($field['kind']) {
                'textarea' => null,
                'belongs-to' => "TextColumn::make('{$field['name']}.{$field['display']}')",
                'toggle' => "IconColumn::make('{$field['name']}')->boolean()",
                'date' => "TextColumn::make('{$field['name']}')->date()->sortable()",
                'text' => "TextColumn::make('{$field['name']}')".($titled ? '' : ($searchable ? '->searchable()' : '').'->sortable()'),
                default => "TextColumn::make('{$field['name']}')",
            };

            $titled = $titled || $field['kind'] === 'text';
        }

        $namespace = self::RESOURCES_NAMESPACE;
        $uses = implode("\n", $lines);
        $formItems = $this->listItems($form);
        $tableItems = $this->listItems(array_values(array_filter($table)));

        return <<<PHP
            <?php

            namespace {$namespace};

            {$uses}

            class {$class} extends Resource
            {
                public static string \$model = {$modelAlias}::class;

                /**
                 * The form's fields, each named by the model's attribute it edits. A field's label is
                 * `hata_resources.<key>.fields.<name>` in the language files (a relationship `Select`'s: its relation's
                 * name).
                 */
                public function form(): array
                {
                    return [{$formItems}];
                }

                /**
                 * The list's columns.
                 */
                public function table(): array
                {
                    return [{$tableItems}];
                }
            }

            PHP;
    }

    /**
     * The items of a returned array, one per line at the indent of a method's body, or nothing for an empty one.
     *
     * @param  list<string>  $items
     */
    private function listItems(array $items): string
    {
        if ($items === []) {
            return '';
        }

        return "\n".implode('', array_map(fn (string $item): string => "            {$item},\n", $items)).'        ';
    }

    private function modelSource(string $class): string
    {
        $namespace = self::MODELS_NAMESPACE;

        return <<<PHP
            <?php

            namespace {$namespace};

            use Hata\Resources\Concerns\Searchable;
            use Illuminate\Database\Eloquent\Model;

            class {$class} extends Model
            {
                use Searchable;
            }

            PHP;
    }

    private function migrationSource(string $table): string
    {
        return <<<PHP
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('{$table}', function (Blueprint \$table) {
                        \$table->id();
                        \$table->string('name');
                        \$table->searchable();
                        \$table->timestamps();
                    });
                }

                public function down(): void
                {
                    Schema::dropIfExists('{$table}');
                }
            };

            PHP;
    }
}
