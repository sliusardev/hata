<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Panels\Panels;
use Hata\Support\Install\ConfigFileEdits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

#[Signature('hata:panel
    {name : The name of the panel, such as Partners or ClientPortal}')]
#[Description('Create a panel (an area behind sign-in with its own brand, menu and resources): its provider in app/Hata/Panels and its config entry')]
class MakePanel extends Command
{
    public function handle(Panels $panels): int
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

        $problem = match (true) {
            $key === 'admin' => 'The id [admin] is the admin: change it with a subclass of Hata\Panels\AdminPanelProvider named in config/hata.php.',
            in_array($key, Panels::RESERVED_IDS, true) => "The id [{$key}] is reserved: other route names start with it. Choose another name.",
            File::exists($classFile) => "The file [{$this->relative($classFile)}] already exists.",
            $panels->find($key) !== null => "The id [{$key}] is already the panel of ".$panels->get($key)->provider()::class.'. Choose another name.',
            default => null,
        };

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        $configLine = "        {$class}::class,\n";
        $edit = [
            'file' => $configFile,
            'lines' => "use {$fqcn};\n\n'panels' => [\n{$configLine}],\n",
            'inserts' => [['section' => 'panels', 'lines' => $configLine]],
            'import' => $fqcn,
            'expect' => 'panels',
            'contains' => $fqcn,
        ];

        $files = new ConfigFileEdits;
        $originals = [];
        $created = [];

        try {
            $files->ensureFiles([$edit], $configFile, [], $created);

            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, strtr(File::get(Hata::path('stubs/panel-provider.stub')), [
                '{{ class }}' => $class,
                '{{ key }}' => $key,
                '{{ title }}' => Str::ucfirst(Str::lower(Str::snake($name, ' '))),
            ]));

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

        if ($updated) {
            $this->components->twoColumnDetail($this->relative($configFile), 'updated');
        } else {
            $this->components->warn("Could not update {$this->relative($configFile)}. Add these lines by hand:");
            $this->line($edit['lines']);
        }

        $this->components->bulletList([
            "Narrow canAccess() in {$class} to the users the panel is for: as written, everyone signed in may enter.",
            'List its resources and pages in panel(): ->resources([OrderResource::class]), ->pages([ReportsPage::class]).',
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
