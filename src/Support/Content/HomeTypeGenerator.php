<?php

namespace Hata\Support\Content;

use Hata\Content\Types\HomeType;
use Hata\Support\Install\ConfigFileEdits;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Throwable;

/**
 * Writes the site's own home page type (`hata:home`): `app/Hata/HomeType.php`, a subclass of `Hata\Content\Types\HomeType`
 * with an example of sectioned fields, and names it in the site's `config/hata.php` → `content.home` (the file is
 * published first when the site has none): the line `'home' => …,` is replaced, or added to the `content` section
 * when the file has none. A file of another shape, or one that no longer loads with the line, is left as it was and
 * the line is returned to be added by hand. The home type keeps Hata's translations and permissions (`home.*`).
 */
class HomeTypeGenerator
{
    public const string NAMESPACE = 'App\\Hata';

    public const string CLASS_NAME = self::NAMESPACE.'\\HomeType';

    private readonly string $classFile;

    private readonly string $configFile;

    private readonly ConfigFileEdits $files;

    public function __construct(?string $classFile = null, ?string $configFile = null)
    {
        $this->classFile = $classFile ?? app_path('Hata/HomeType.php');
        $this->configFile = $configFile ?? config_path('hata.php');
        $this->files = new ConfigFileEdits;
    }

    /**
     * @throws InvalidArgumentException when the class file already exists
     */
    public function generate(): GeneratedContentType
    {
        if (File::exists($this->classFile)) {
            throw new InvalidArgumentException("The file [{$this->classFile}] already exists.");
        }

        $line = "        'home' => \\".self::CLASS_NAME."::class,\n";
        $created = [];
        $originals = [];
        $manual = [];
        $updated = [];

        try {
            $this->files->ensureFiles([], $this->configFile, [], $created);
            File::ensureDirectoryExists(dirname($this->classFile));
            File::put($this->classFile, $this->classSource());

            if ($this->setConfigLine($line, $originals)) {
                $updated[] = $this->configFile;
            } else {
                $manual[] = ['file' => $this->configFile, 'lines' => "'content' => [\n{$line}],\n"];
            }
        } catch (Throwable $exception) {
            foreach ($originals as $file => $original) {
                @file_put_contents($file, $original);
            }

            File::delete($this->classFile);

            foreach ($created as $file) {
                File::delete($file);
            }

            throw $exception;
        }

        /** @var class-string $class the site's class (not loaded yet), named as Hata's */
        $class = self::NAMESPACE.'\\'.class_basename(HomeType::class);

        return new GeneratedContentType('home', $class, $this->classFile, $updated, $manual, $created);
    }

    /**
     * Replaces the config's `'home' => …,` line (one line of its own) with the site's class, or adds the line to the
     * `content` section when there is none; checks that the file then loads with `content.home` naming the class.
     *
     * @param  array<string, string>  $originals
     */
    private function setConfigLine(string $line, array &$originals): bool
    {
        if (! File::isFile($this->configFile)) {
            return false;
        }

        $original = File::get($this->configFile);
        $replaced = $this->replacedInContent($original, $line);

        if ($replaced !== null) {
            File::put($this->configFile, $replaced);
        }

        $done = $this->files->apply([
            'file' => $this->configFile,
            'lines' => $line,
            'inserts' => [['section' => 'content', 'lines' => $line]],
            'import' => null,
            'expect' => 'content.home',
            'contains' => self::CLASS_NAME,
        ], $originals);

        // the file as it was before either change (`apply()` keeps the replaced text)
        $originals[$this->configFile] = $original;

        if (! $done) {
            File::put($this->configFile, $original);
        }

        return $done;
    }

    /**
     * The config's text with the `content` section's own `'home' => …,` line (one line, at the section's key indent)
     * replaced, or null when the section or the line is not there in that shape. A `'home'` key of another section is
     * left alone.
     */
    private function replacedInContent(string $source, string $line): ?string
    {
        if (preg_match("/^    'content' => \\[\\n/m", $source, $open, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $open[0][1] + strlen($open[0][0]);

        if (preg_match('/^    \\],\\n/m', $source, $close, PREG_OFFSET_CAPTURE, $start) !== 1) {
            return null;
        }

        $section = substr($source, $start, $close[0][1] - $start);
        $replaced = preg_replace("/^ {8}'home' => [^\\n]*,\\n/m", $line, $section, 1, $count);

        return $count === 1 && is_string($replaced) ? substr_replace($source, $replaced, $start, strlen($section)) : null;
    }

    private function classSource(): string
    {
        return <<<'PHP'
            <?php

            namespace App\Hata;

            use Hata\Content\Types\HomeType as BaseHomeType;
            use Hata\Forms\Components\Section;
            use Hata\Forms\Components\Textarea;
            use Hata\Forms\Components\TextInput;

            /**
             * The site's home page: one record per content language, edited from the "Home page" menu item and drawn
             * at `/` by the theme's `home.blade.php`. Its own fields are read there with `$record->fieldValue('hero_title')`
             * (a `shared()` one too).
             *
             * Its templates are files of the theme's `home/` folder: `template($record)` may return a key such as
             * `'promo'` (`home/promo.blade.php`), by `$record->locale` say, before the editor's choice. A language
             * whose home is not published draws `home/unpublished/default.blade.php`, or the key
             * `unpublishedTemplate(string $locale)` returns (`home/unpublished/<key>.blade.php`); null keeps the
             * default for every language.
             */
            class HomeType extends BaseHomeType
            {
                public function fields(): array
                {
                    return [
                        Section::make('Hero')->schema([
                            TextInput::make('hero_title')->label('Heading')->rules(['max:255']),
                            Textarea::make('hero_text')->label('Text')->rules(['max:1000']),
                        ]),
                        Section::make('Call to action')->schema([
                            TextInput::make('cta_label')->label('Button text')->rules(['max:60']),
                            TextInput::make('cta_url')->label('Button link')->url()->rules(['max:255']),
                        ])->aside(),
                    ];
                }
            }

            PHP;
    }
}
