<?php

namespace Hata\Support\Pages;

use Hata\Hata;
use Hata\Pages\Cluster;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Support\Install\ConfigFileEdits;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Writes a new page into the site (`hata:page`): its class (`app/Hata/Pages/<Name>Page.php`), its entry in the
 * site's `config/hata.php` → `pages` (the file is published first when the site has none), and its lines in the
 * site's `lang/<locale>/hata_pages.php` (the label and a label per column) and `hata_permissions.php` (the group and its `view`)
 * for every interface language, English text in each, to be translated; a missing file is created.
 *
 * The page starts as a table of the site's users (its user model, read from the config), drawn by `Page`'s own view
 * with the shared header and table, so it looks like a resource's list at once; the developer replaces the model, the
 * columns and the query, or overrides `render()` with a view of the page's own.
 *
 * The config and language files are edited by `ConfigFileEdits`; a file of another shape is left alone and its lines
 * are returned to be added by hand. Everything written is undone when a step fails.
 */
class PageGenerator
{
    private const string PAGES_NAMESPACE = 'App\\Hata\\Pages';

    private const string CLUSTERS_NAMESPACE = 'App\\Hata\\Clusters';

    /**
     * The columns the page starts with, with their labels.
     */
    private const array COLUMNS = ['name' => 'Name', 'email' => 'Email', 'created_at' => 'Created'];

    private readonly string $appPath;

    private readonly string $langPath;

    private readonly string $configFile;

    private readonly ConfigFileEdits $files;

    public function __construct(
        private readonly Pages $pages,
        private readonly PermissionRegistry $permissions,
        ?string $appPath = null,
        ?string $langPath = null,
        ?string $configFile = null,
    ) {
        $this->appPath = $appPath ?? app_path();
        $this->langPath = $langPath ?? lang_path();
        $this->configFile = $configFile ?? config_path('hata.php');
        $this->files = new ConfigFileEdits;
    }

    /**
     * @param  string  $name  The page's name, such as `Reports` or `SalesSummary` (a trailing `Page` is dropped).
     * @param  string|null  $cluster  The cluster the page is a tab of: a name in `app/Hata/Clusters` (`Reports` or
     *                                `ReportsCluster`) or a class name with its namespace; the page then declares `cluster()`.
     *
     * @throws InvalidArgumentException when a name is unusable, the class file exists or the key is taken
     */
    public function generate(string $name, ?string $cluster = null): GeneratedPage
    {
        $clusterClass = $cluster !== null ? $this->clusterClass($cluster) : null;

        $studly = Str::studly(preg_replace('/Page\z/', '', trim($name)) ?? '');

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $studly) !== 1) {
            throw new InvalidArgumentException("The name [{$name}] cannot be a class name. Use the page's name, such as Reports.");
        }

        $class = $studly.'Page';
        $fqcn = self::PAGES_NAMESPACE.'\\'.$class;
        $key = Str::kebab($studly);
        $classFile = $this->appPath.'/Hata/Pages/'.$class.'.php';

        $this->assertUsable($key, $classFile);

        $label = Str::ucfirst(Str::lower(Str::snake($studly, ' ')));
        $edits = $this->edits($key, $fqcn, $label);

        $originals = [];
        $created = [];
        $updated = [];
        $manual = [];

        try {
            $this->files->ensureFiles($edits, $this->configFile, ['hata_permissions.php' => ['groups', 'items']], $created);

            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, $this->classSource($class, $key, $clusterClass));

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

        $path = $this->address($clusterClass, $key, trim((string) config('hata.panel.path'), '/'));

        /** @var class-string<Page> $fqcn */
        return new GeneratedPage($key, $fqcn, $classFile, $created, $updated, $manual, $path);
    }

    /**
     * The class of the cluster `--cluster` names: as given when it has a namespace, else `App\Hata\Clusters\<Name>Cluster`.
     *
     * @return class-string<Cluster>
     *
     * @throws InvalidArgumentException when it cannot be a class name, or the class does not exist or is not a `Cluster`
     */
    private function clusterClass(string $cluster): string
    {
        $given = ltrim(trim($cluster), '\\');

        if (str_contains($given, '\\')) {
            $class = $given;
        } else {
            $studly = Str::studly(preg_replace('/Cluster\z/', '', $given) ?? '');
            $class = $studly !== '' ? self::CLUSTERS_NAMESPACE.'\\'.$studly.'Cluster' : '';
        }

        if (preg_match('/\A([A-Z_a-z][A-Za-z0-9_]*\\\\)*[A-Z_a-z][A-Za-z0-9_]*\z/', $class) !== 1) {
            throw new InvalidArgumentException("The cluster [{$cluster}] cannot be a class name. Use the cluster's name, such as Reports.");
        }

        if (! class_exists($class)) {
            throw new InvalidArgumentException("The cluster [{$cluster}] has no class [{$class}]. Write it first: php artisan hata:cluster {$cluster}.");
        }

        if (! is_subclass_of($class, Cluster::class)) {
            throw new InvalidArgumentException("The cluster [{$cluster}] is the class [{$class}], which is not a subclass of ".Cluster::class.'.');
        }

        return $class;
    }

    /**
     * The page's address from the site root: `<admin>/<key>`, `<admin>/<cluster key>/<key>` in a cluster, or
     * `<cluster path>/<key>` in a cluster with its own path.
     *
     * @param  class-string<Cluster>|null  $cluster
     */
    private function address(?string $cluster, string $key, string $admin): string
    {
        if ($cluster === null) {
            return "{$admin}/{$key}";
        }

        $instance = app($cluster);

        return ($instance->path() ?? "{$admin}/{$instance->key()}").'/'.$key;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertUsable(string $key, string $classFile): void
    {
        if (File::exists($classFile)) {
            throw new InvalidArgumentException("The file [{$classFile}] already exists.");
        }

        if ($this->pages->has($key)) {
            throw new InvalidArgumentException("The page [{$key}] is already registered.");
        }

        if (in_array($key, Pages::takenSegments(), true)) {
            throw new InvalidArgumentException("The key [{$key}] is the first segment of the admin's own pages. Choose another name.");
        }

        if (array_key_exists($key, $this->permissions->groups())) {
            throw new InvalidArgumentException("The key [{$key}] is already a permission group; the page would share its permissions. Choose another name.");
        }
    }

    /**
     * The edits to the config and language files: where the lines go and how to tell that they arrived.
     *
     * @return list<array{file: string, lines: string, inserts: list<array{section: string|null, lines: string, parent?: string}>, import: string|null, expect: string, contains: string|null}>
     */
    private function edits(string $key, string $fqcn, string $label): array
    {
        $configLine = '        '.class_basename($fqcn)."::class,\n";

        $edits = [[
            'file' => $this->configFile,
            'lines' => "use {$fqcn};\n\n'pages' => [\n{$configLine}],\n",
            'inserts' => [['section' => 'pages', 'lines' => $configLine]],
            'import' => $fqcn,
            'expect' => 'pages',
            'contains' => $fqcn,
        ]];

        $page = "    '{$key}' => [\n        ".$this->files->pair('label', $label)."\n        'fields' => [\n";

        foreach (self::COLUMNS as $column => $columnLabel) {
            $page .= '            '.$this->files->pair($column, $columnLabel)."\n";
        }

        $page .= "        ],\n    ],\n";
        $group = '        '.$this->files->pair($key, $label)."\n";
        $items = "        '{$key}' => [\n            ".$this->files->pair('view', 'View '.Str::lower($label))."\n        ],\n";

        foreach (array_keys((array) config('hata.panel.interface_locales')) as $locale) {
            $directory = $this->langPath.'/'.$locale;

            $edits[] = [
                'file' => $directory.'/hata_pages.php',
                'lines' => $page,
                'inserts' => [['section' => null, 'lines' => $page]],
                'import' => null,
                'expect' => "{$key}.label",
                'contains' => null,
            ];

            $edits[] = [
                'file' => $directory.'/hata_permissions.php',
                'lines' => "'groups' => [\n{$group}],\n'items' => [\n{$items}],\n",
                'inserts' => [['section' => 'groups', 'lines' => $group], ['section' => 'items', 'lines' => $items]],
                'import' => null,
                'expect' => "items.{$key}.view",
                'contains' => null,
            ];
        }

        return $edits;
    }

    /**
     * @param  class-string<Cluster>|null  $cluster
     */
    private function classSource(string $class, string $key, ?string $cluster = null): string
    {
        $namespace = self::PAGES_NAMESPACE;
        $model = Hata::userModel();
        $modelName = class_basename($model);
        $address = $this->address($cluster, $key, '<admin path>');
        $clusterImport = $cluster !== null ? "use {$cluster};\n" : '';
        $clusterName = $cluster !== null ? class_basename($cluster) : '';
        $clusterMethod = $cluster !== null ? <<<PHP


                /**
                 * The cluster the page is a tab of; the page is served at /{$address}.
                 */
                public function cluster(): ?string
                {
                    return {$clusterName}::class;
                }
            PHP : '';

        return <<<PHP
            <?php

            namespace {$namespace};

            {$clusterImport}use {$model};
            use Hata\\Pages\\Page;
            use Hata\\Tables\\Columns\\TextColumn;

            /**
             * The page at /{$address}, shown to users with the permission {$key}.view, declared as a resource is. Its
             * labels are `hata_pages.{$key}.*` in the language files. It starts as a table of the site's users: replace the
             * model, the columns and the query (`getEloquentQuery()`, `filters()`, `defaultSort()`) with the page's own data, or
             * override `render()` with a view of the page's own.
             */
            class {$class} extends Page
            {
                public static string \$model = {$modelName}::class;

                /**
                 * The table's columns. A column's label is `hata_pages.{$key}.fields.<name>` in the language files.
                 */
                public function table(): array
                {
                    return [
                        TextColumn::make('name')->sortable(),
                        TextColumn::make('email')->sortable(),
                        TextColumn::make('created_at')->date()->sortable(),
                    ];
                }

                public function defaultSort(): array
                {
                    return ['created_at', 'desc'];
                }{$clusterMethod}
            }

            PHP;
    }
}
