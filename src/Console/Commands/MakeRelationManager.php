<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Resources\RelationManagers\RelationKind;
use Hata\Resources\Resource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Throwable;

#[Signature('hata:relation-manager
    {resource : The resource, such as Equipment or EquipmentResource (app/Hata/Resources/EquipmentResource.php; not in a subfolder)}
    {relationship : The relation method on the resource\'s model, such as parts}
    {--attach : A many-to-many manager with a pivot form}
    {--form : An own form() and table() rather than the related resource\'s}
    {--force : Overwrite the manager if it exists}')]
#[Description('Create a relation manager beside its resource and list it in the resource\'s getRelations()')]
class MakeRelationManager extends Command
{
    private const string RESOURCES_NAMESPACE = 'App\\Hata\\Resources';

    public function handle(): int
    {
        $resource = Str::studly(trim((string) $this->argument('resource')));
        $resource = Str::endsWith($resource, 'Resource') ? $resource : $resource.'Resource';
        $relationship = trim((string) $this->argument('relationship'));
        $resourceFile = app_path("Hata/Resources/{$resource}.php");

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $resource) !== 1 || ! is_file($resourceFile)) {
            $this->components->error("There is no resource [{$resource}]: {$this->relative($resourceFile)} does not exist. Give a resource of app/Hata/Resources, such as Equipment.");

            return self::FAILURE;
        }

        if (preg_match('/\A[a-z][A-Za-z0-9]*\z/', $relationship) !== 1) {
            $this->components->error("[{$relationship}] is not a relation method: give the method's name on the model, such as parts or spareParts.");

            return self::FAILURE;
        }

        $problem = $this->relationProblem(self::RESOURCES_NAMESPACE.'\\'.$resource, $relationship);

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        $class = Str::studly($relationship).'RelationManager';
        $namespace = self::RESOURCES_NAMESPACE."\\{$resource}\\RelationManagers";
        $file = app_path("Hata/Resources/{$resource}/RelationManagers/{$class}.php");

        if (is_file($file) && ! $this->option('force')) {
            $this->components->error("{$this->relative($file)} already exists. Nothing was changed (--force overwrites it).");

            return self::FAILURE;
        }

        $original = (string) file_get_contents($resourceFile);
        $edited = $this->listed($original, "{$namespace}\\{$class}", $class);

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, $this->source($namespace, $class, $resource, $relationship));

        if ($edited !== null && $edited !== $original) {
            file_put_contents($resourceFile, $edited);
        }

        $this->components->info("Relation manager [{$relationship}] created for [{$resource}].");
        $this->components->twoColumnDetail($this->relative($file), 'created');

        if ($edited === null) {
            $this->components->warn("Hata did not edit {$this->relative($resourceFile)}: its getRelations() is not a plain list. Return the manager from it:");
            $this->line("    \\{$namespace}\\{$class}::class,");
        } elseif ($edited !== $original) {
            $this->components->twoColumnDetail($this->relative($resourceFile), 'updated');
        }

        return self::SUCCESS;
    }

    /**
     * Why the relation cannot have a manager, when the resource's class loads (the site's autoloader): its model has
     * no such relation, a manager does not take its kind, or `--attach` is given for one that is not many-to-many.
     * Null when it can, or when the class or its model cannot be loaded (nothing to check).
     */
    private function relationProblem(string $resource, string $relationship): ?string
    {
        try {
            if (! class_exists($resource) || ! is_subclass_of($resource, Resource::class)) {
                return null;
            }

            $model = $resource::getModel();
            $instance = new $model;
            $relation = method_exists($instance, $relationship) ? $instance->{$relationship}() : null;
        } catch (Throwable) {
            return null;
        }

        if (! $relation instanceof Relation) {
            return 'The model ['.$model.'] has no relation ['.$relationship.'].';
        }

        $kind = RelationKind::of($relation);

        if ($kind === null) {
            return "The relation [{$relationship}] is a ".class_basename($relation).', a kind a relation manager does not take (hasMany, morphMany, belongsToMany, morphToMany, hasManyThrough).';
        }

        if ($this->option('attach') && ! $kind->isManyToMany()) {
            return "--attach is for a many-to-many relation; [{$relationship}] is a {$kind->value}.";
        }

        return null;
    }

    /**
     * The resource's source with the manager in its `getRelations()`: added to a plain `return [ ... ];` list, or a new
     * method at the end of the class; unchanged when it is listed already; null when the method is there but not a plain
     * list (the site's own logic, left alone). The manager's `use` line goes after the file's last one.
     */
    private function listed(string $source, string $fqcn, string $class): ?string
    {
        if (preg_match('/function\s+getRelations\s*\(\s*\)[^{]*\{(\s*)return\s*\[(.*?)\];\s*\}/s', $source, $match, PREG_OFFSET_CAPTURE) === 1) {
            $items = $match[2][0];

            if (preg_match('/(?<![\\\\\w])'.preg_quote($class, '/').'::class/', $items) === 1 || str_contains($items, $fqcn.'::class')) {
                return $source;
            }

            $indent = Str::afterLast($match[1][0], "\n");
            $list = trim($items) === ''
                ? "[\n{$indent}    {$class}::class,\n{$indent}]"
                : (str_contains($items, "\n")
                    ? '['.rtrim(rtrim($items), ',').",\n{$indent}    {$class}::class,\n{$indent}]"
                    : '['.rtrim(trim($items), ',').", {$class}::class]");
            $start = $match[2][1] - 1;
            $source = substr_replace($source, $list, $start, strlen($items) + 2);
        } elseif (preg_match('/function\s+getRelations\s*\(/', $source) === 1) {
            return null;
        } else {
            $end = strrpos($source, '}');

            if ($end === false) {
                return null;
            }

            $method = "\n\n    public function getRelations(): array\n    {\n        return [\n            {$class}::class,\n        ];\n    }\n";
            $source = rtrim(substr($source, 0, $end)).$method.substr($source, $end);
        }

        return $this->imported($source, $fqcn);
    }

    private function imported(string $source, string $fqcn): string
    {
        $line = "use {$fqcn};";

        if (str_contains($source, $line."\n")) {
            return $source;
        }

        $head = (string) strstr($source, "\nclass ", true) ?: $source;

        if (preg_match_all('/^use [^;]+;$/m', $head, $uses, PREG_OFFSET_CAPTURE) > 0) {
            [$text, $offset] = $uses[0][count($uses[0]) - 1];
            $at = $offset + strlen($text);

            return substr_replace($source, "\n".$line, $at, 0);
        }

        return (string) preg_replace('/^(namespace [^;]+;)$/m', "$1\n\n".$line, $source, 1);
    }

    private function source(string $namespace, string $class, string $resource, string $relationship): string
    {
        $uses = ['Hata\Resources\RelationManagers\RelationManager'];
        $members = [];

        if ($this->option('form')) {
            array_unshift($uses, 'Hata\Forms\Components\TextInput');
            $uses[] = 'Hata\Tables\Columns\TextColumn';
            $members[] = <<<'PHP'

                    protected static ?string $recordTitleAttribute = 'name';

                    public function form(): array
                    {
                        return [
                            TextInput::make('name')->required(),
                        ];
                    }

                    public function table(): array
                    {
                        return [
                            TextColumn::make('name')->searchable()->sortable(),
                        ];
                    }
                PHP;
        }

        if ($this->option('attach')) {
            $members[] = <<<'PHP'

                    /**
                     * The pivot's fields, filled on attach and edit; each one a column of the relationship's withPivot().
                     */
                    public function pivotForm(): array
                    {
                        return [
                            // \Hata\Forms\Components\TextInput::make('note'),
                        ];
                    }
                PHP;
        }

        $body = $members === [] ? '' : implode("\n", $members)."\n";

        return strtr((string) file_get_contents(Hata::path('stubs/relation-manager.stub')), [
            '{{ namespace }}' => $namespace,
            '{{ uses }}' => implode("\n", array_map(fn (string $use): string => "use {$use};", $uses)),
            '{{ class }}' => $class,
            '{{ resource }}' => $resource,
            '{{ relationship }}' => $relationship,
            '{{ members }}' => $body,
        ]);
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
