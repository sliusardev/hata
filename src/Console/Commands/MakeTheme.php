<?php

namespace Hata\Console\Commands;

use Hata\Hata;
use Hata\Support\Localization\ContentLocales;
use Hata\Themes\ThemeRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;

/**
 * Writes a working starter theme into the site's themes folder (`config('hata.themes.path')`) from `stubs/theme`: a
 * manifest with three settings and one template, a layout, a view for every kind of page, partials, plain CSS, the
 * theme's strings for every content language and `src/Theme.php` in `Themes\<StudlyKey>`. It is the only way Hata
 * writes into `themes/`; it never overwrites a folder that exists. The key must start with a letter, since a theme's
 * code lives in a namespace named after it.
 */
#[Signature('hata:theme
    {key : The theme\'s folder name: lowercase letters and digits joined by hyphens, such as my-site}
    {--name= : The name shown in the admin (default: the key in title case)}')]
#[Description('Create a starter theme in the themes folder')]
class MakeTheme extends Command
{
    /**
     * The stub of the theme's strings, written once per content language as `lang/<code>/trans.php`.
     */
    private const string LANG_STUB = 'lang/trans.php';

    public function handle(ThemeRepository $themes): int
    {
        $key = (string) $this->argument('key');

        if (! $themes->isKey($key) || ! preg_match('/^[a-z]/', $key)) {
            $this->components->error('The key must be lowercase letters and digits joined by single hyphens, starting with a letter, such as my-site.');

            return self::FAILURE;
        }

        $folder = $themes->path($key);

        if (file_exists($folder) || is_link($folder)) {
            $this->components->error("{$this->relative($folder)} already exists. Nothing was changed.");

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));
        $name = $name !== '' ? $name : Str::headline($key);
        $replace = [
            '__THEME_NAME__' => var_export($name, true),
            '__THEME_NAMESPACE__' => 'Themes\\'.Str::studly($key),
        ];

        // Written into a dot-led sibling (never listed: not a key) and renamed at the end, so a failed run leaves
        // no half-written theme that would block a retry.
        $temporary = dirname($folder).DIRECTORY_SEPARATOR.".{$key}-tmp-".Str::lower(Str::random(8));

        try {
            $this->writeStarter($temporary, $replace);

            if (file_exists($folder) || ! @rename($temporary, $folder)) {
                throw new RuntimeException("could not move the theme into {$this->relative($folder)}.");
            }
        } catch (Throwable $e) {
            File::deleteDirectory($temporary);
            $this->components->error("The theme could not be written: {$e->getMessage()} Nothing was left behind.");

            return self::FAILURE;
        }

        $this->components->info("Theme [{$key}] created in {$this->relative($folder)}.");
        $this->line('  Next steps:');
        $this->line('  - Open Admin > Themes, preview "'.OutputFormatter::escape($name).'" or activate it.');
        $this->line('  - Its settings (colour scheme, accent colour, footer text) are under Settings on its card.');
        $this->line('  - Optional: php artisan hata:themes-link, so the web server serves its assets/ folder itself.');

        return self::SUCCESS;
    }

    /**
     * Every stub into `$folder`, the theme's strings once per content language and the fallback locale (the admin
     * reads the settings' labels in the interface language, then the fallback). Throws when a write fails.
     *
     * @param  array<string, string>  $replace
     */
    private function writeStarter(string $folder, array $replace): void
    {
        $codes = array_values(array_unique([...app(ContentLocales::class)->codes(), (string) config('app.fallback_locale', 'en')]));

        foreach (File::allFiles(Hata::path('stubs/theme')) as $stub) {
            $relative = Str::beforeLast(str_replace('\\', '/', $stub->getRelativePathname()), '.stub');
            $contents = $this->contents($stub, $replace);

            if ($relative === self::LANG_STUB) {
                foreach ($codes as $code) {
                    $this->write("{$folder}/lang/{$code}/trans.php", $contents);
                }

                continue;
            }

            $this->write("{$folder}/{$relative}", $contents);
        }
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function contents(SplFileInfo $stub, array $replace): string
    {
        $contents = $stub->getContents();

        // Only the PHP files carry placeholders; a Blade view is copied as it is.
        return str_ends_with($stub->getFilename(), '.php.stub') && ! str_ends_with($stub->getFilename(), '.blade.php.stub')
            ? strtr($contents, $replace)
            : $contents;
    }

    private function write(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("could not create {$this->relative($directory)}.");
        }

        if (@file_put_contents($path, $contents) === false) {
            throw new RuntimeException("could not write {$this->relative($path)}.");
        }
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path().DIRECTORY_SEPARATOR) ? substr($path, strlen(base_path()) + 1) : $path;
    }
}
