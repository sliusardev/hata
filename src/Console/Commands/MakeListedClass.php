<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Support\Install\ConfigFileEdits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * A generator of a class a list in `config/hata.php` names (a channel, a payment provider): writes the class from its
 * stub and adds it to the list. Whatever goes wrong, nothing stays changed.
 */
abstract class MakeListedClass extends Command
{
    /**
     * What it makes, as its messages say it: "channel".
     */
    abstract protected function thing(): string;

    /**
     * The end of the class' name: "Channel".
     */
    abstract protected function suffix(): string;

    /**
     * The folder of the classes, in `app/Hata`: "Channels".
     */
    abstract protected function folder(): string;

    /**
     * The stub in Hata's `stubs/`.
     */
    abstract protected function stub(): string;

    /**
     * The list in `config/hata.php`: its section and its key.
     *
     * @return array{string, string}
     */
    abstract protected function listedIn(): array;

    /**
     * The types there are.
     *
     * @return list<string>
     */
    abstract protected function taken(): array;

    /**
     * What to do next, a line each.
     *
     * @return list<string>
     */
    abstract protected function next(): array;

    public function handle(ConfigFileEdits $files): int
    {
        $thing = $this->thing();
        $name = Str::studly(preg_replace('/'.$this->suffix().'\z/', '', trim((string) $this->argument('name'))) ?? '');
        $class = $name.$this->suffix();
        $type = Str::kebab($name);
        $classFile = app_path("Hata/{$this->folder()}/{$class}.php");
        $configFile = config_path('hata.php');

        $problem = match (true) {
            $this->laravel->configurationIsCached() => "The config is cached, so the {$thing}s of config/hata.php may not be the registered ones. Run `php artisan config:clear` first.",
            preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $name) !== 1 => "The name [{$this->argument('name')}] cannot be a class name. Use the {$thing}'s name in Latin letters.",
            strlen($type) > 64 => 'The name is too long: 64 characters at most.',
            in_array($type, $this->taken(), true) => "There is a {$thing} [{$type}] already. Choose another name.",
            File::exists($classFile) => "The file [{$this->relative($classFile)}] already exists.",
            default => null,
        };

        if ($problem !== null) {
            $this->components->error($problem.' Nothing was changed.');

            return self::FAILURE;
        }

        [$section, $list] = $this->listedIn();
        $fqcn = "App\\Hata\\{$this->folder()}\\{$class}";
        $edit = [
            'file' => $configFile,
            'lines' => "use {$fqcn};\n\n'{$section}' => [\n    '{$list}' => [\n        {$class}::class,\n    ],\n],\n",
            'inserts' => [['section' => $list, 'parent' => $section, 'lines' => "            {$class}::class,\n"]],
            'import' => $fqcn,
            'expect' => "{$section}.{$list}",
            'contains' => $fqcn,
        ];
        $created = [];
        $originals = [];

        try {
            $files->ensureFiles([$edit], $configFile, [], $created);
            File::ensureDirectoryExists(dirname($classFile));
            File::put($classFile, strtr(File::get(Hata::path('stubs/'.$this->stub())), [
                '{{ class }}' => $class,
                '{{ type }}' => $type,
                '{{ label }}' => Str::headline($name),
            ]));
            $listed = $files->apply($edit, $originals);
        } catch (Throwable $exception) {
            foreach ($originals as $file => $original) {
                File::put($file, $original);
            }

            File::delete([$classFile, ...$created]);
            $this->components->error('Nothing was changed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(ucfirst($thing)." [{$type}] created.");
        $this->components->twoColumnDetail($this->relative($classFile), 'created');

        if ($listed) {
            $this->components->twoColumnDetail($this->relative($configFile), $created === [] ? 'updated' : 'published');
        } else {
            $this->components->warn("Could not update {$this->relative($configFile)}. Add these lines by hand:");
            $this->line($edit['lines']);
        }

        $this->components->bulletList([
            ...$this->next(),
            'Where the config is cached (a production server), rebuild the cache when you deploy (`php artisan optimize`).',
        ]);

        return self::SUCCESS;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().'/') ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
