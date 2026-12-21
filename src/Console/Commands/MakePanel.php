<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Panels\AdminPanelProvider;
use Hata\Panels\PanelPath;
use Hata\Panels\Panels;
use Hata\Support\Install\ConfigFileEdits;
use Hata\Support\Install\HostFiles;
use Hata\Support\Install\HostFileStatus;
use Hata\Support\Install\HostPaths;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

#[Signature('hata:panel
    {name : The name of the panel, such as Partners or ClientPortal}')]
#[Description('Create a panel (an area behind sign-in with its own brand, menu and resources): its provider in app/Hata/Panels, its config entry, and its own CSS in resources/css/panels with its Vite input')]
class MakePanel extends Command
{
    public function handle(Panels $panels, HostFiles $hostFiles): int
    {
        if ($this->laravel->configurationIsCached()) {
            $this->components->error('The config is cached, so the panels of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.');

            return self::FAILURE;
        }

        $name = Str::studly(preg_replace('/(Panel)?(Provider)?\z/', '', trim((string) $this->argument('name'))) ?? '');

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $name) !== 1) {
            $this->components->error("The name [{$this->argument('name')}] cannot be a class name. Use the panel's name, such as Partners.");

            return self::FAILURE;
        }

        $class = $name.'PanelProvider';
        $fqcn = 'App\\Hata\\Panels\\'.$class;
        $key = Str::kebab($name);
        $classFile = $this->laravel->path("Hata/Panels/{$class}.php");
        $configFile = $this->laravel->configPath('hata.php');
        $paths = $this->laravel->bound(HostPaths::class) ? $this->laravel->make(HostPaths::class) : HostPaths::forApplication();
        $cssFile = $paths->panelCss($key);
        $cssEntry = $paths->relative($cssFile);

        $problem = match (true) {
            $key === 'admin' => 'The id [admin] is the admin: change it with a subclass of Hata\Panels\AdminPanelProvider named in config/hata.php.',
            in_array($key, Panels::RESERVED_IDS, true) => "The id [{$key}] is reserved: other route names start with it. Choose another name.",
            File::exists($classFile) => "The file [{$this->relative($classFile)}] already exists.",
            $panels->find($key) !== null => "The id [{$key}] is already the panel of ".$panels->get($key)->provider()::class.'. Choose another name.',
            default => $this->pathProblem($key),
        };

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        $files = new ConfigFileEdits;
        $originals = [];
        $created = [];

        try {
            $files->ensureFiles([], $configFile, [], $created);
            $edit = $this->edit($configFile, $class, $fqcn);

            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, strtr(File::get(Hata::path('stubs/panel-provider.stub')), [
                '{{ class }}' => $class,
                '{{ key }}' => $key,
                '{{ title }}' => Str::ucfirst(Str::lower(Str::snake($name, ' '))),
                '{{ css }}' => $cssEntry,
            ]));

            // the panel's own CSS (never over a file of the site's own) and its Vite input
            $css = $hostFiles->addPanelCss($cssFile);

            if ($css->status === HostFileStatus::Changed) {
                $created[] = $cssFile;
            }

            if (is_file($paths->viteConfig)) {
                $originals[$paths->viteConfig] = File::get($paths->viteConfig);
            }

            $vite = $hostFiles->addViteInput($paths->viteConfig, $cssEntry);
            $updated = $files->apply($edit, $originals);
        } catch (Throwable $exception) {
            foreach ($originals as $file => $original) {
                @file_put_contents($file, $original);
            }

            File::delete([$classFile, ...$created]);
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Panel [{$key}] created at /{$key}.");
        $this->components->twoColumnDetail($this->relative($classFile), 'created');

        if (in_array($configFile, $created, true)) {
            $this->components->twoColumnDetail($this->relative($configFile), 'published');
        }

        $this->components->twoColumnDetail($cssEntry, match ($css->status) {
            HostFileStatus::Changed => 'created',
            HostFileStatus::AlreadyDone => 'kept (the site\'s own)',
            HostFileStatus::Unrecognized => 'not written',
        });
        $this->components->twoColumnDetail($paths->relative($paths->viteConfig), match ($vite->status) {
            HostFileStatus::Changed => 'updated',
            HostFileStatus::AlreadyDone => 'has the input already',
            HostFileStatus::Unrecognized => 'not updated',
        });

        foreach ([$css, $vite] as $result) {
            if ($result->status === HostFileStatus::Unrecognized) {
                $this->components->warn($result->lines);
            }
        }

        if (! $updated) {
            $this->components->warn("Could not update {$this->relative($configFile)}. The panel is not registered until its panels list holds these lines (the admin first); add them by hand:");
            $this->line($edit['lines']);

            return self::FAILURE;
        }

        $this->components->twoColumnDetail($this->relative($configFile), 'updated');

        $this->components->bulletList([
            "Narrow canAccess() in {$class} to the users the panel is for: as written, everyone signed in may enter.",
            'List its resources and pages in panel(): ->resources([OrderResource::class]), ->pages([ReportsPage::class]).',
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
            "Run `npm run build` (or `npm run dev`) so the panel's CSS ({$cssEntry}) is built.",
        ]);

        return self::SUCCESS;
    }

    /**
     * The edit of the site's config: the class added to its `panels` list, or, for a config published before panels
     * existed (no `panels` key), the whole section at its end with the admin first, in the file's comment-block style.
     * The lines to add by hand always name the admin, without which no panel is valid.
     *
     * @return array{file: string, lines: string, inserts: list<array{section: string|null, lines: string}>, import: string, expect: string, contains: string}
     */
    private function edit(string $configFile, string $class, string $fqcn): array
    {
        $configLine = "        {$class}::class,\n";
        $source = File::get($configFile);
        $admin = str_contains($source, 'use '.AdminPanelProvider::class.";\n") ? 'AdminPanelProvider' : '\\'.AdminPanelProvider::class;

        try {
            $config = (static fn (string $file): mixed => require $file)($configFile);
        } catch (Throwable) {
            $config = null;
        }

        $insert = is_array($config) && ! array_key_exists('panels', $config)
            ? ['section' => null, 'lines' => implode("\n", [
                '',
                '    /*',
                '    |--------------------------------------------------------------------------',
                '    | Panels',
                '    |--------------------------------------------------------------------------',
                '    |',
                '    | The areas behind sign-in, one PanelProvider class each, in this order',
                '    | (the first a user may enter is where /dashboard sends them). The admin',
                '    | is Hata\\Panels\\AdminPanelProvider (or a subclass of it, in its place);',
                '    | add a panel of your own after it.',
                '    |',
                '    */',
                '',
                "    'panels' => [",
                "        {$admin}::class,",
                rtrim($configLine),
                '    ],',
                '',
            ])]
            : ['section' => 'panels', 'lines' => $configLine];

        return [
            'file' => $configFile,
            'lines' => 'use '.AdminPanelProvider::class.";\nuse {$fqcn};\n\n'panels' => [\n        AdminPanelProvider::class,\n{$configLine}],\n",
            'inserts' => [$insert],
            'import' => $fqcn,
            'expect' => 'panels',
            'contains' => $fqcn,
        ];
    }

    /**
     * Why the panel may not take its path (`PanelPath::resolve()`: a segment Laravel, Fortify or Hata takes, a content
     * language code or prefix, the first segment of a site route), so no panel is written that fails every boot.
     */
    private function pathProblem(string $key): ?string
    {
        try {
            PanelPath::resolve($key, $key);
        } catch (InvalidArgumentException $exception) {
            return rtrim($exception->getMessage(), '.').'. Choose another name.';
        }

        return null;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
