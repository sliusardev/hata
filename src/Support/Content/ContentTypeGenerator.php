<?php

namespace Hata\Support\Content;

use Hata\Hata;
use Hata\Models\Entry;
use Hata\Rules\EntrySlug;
use Hata\Support\Install\ConfigFileEdits;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Writes a new content type into the site: its class (`app/ContentTypes`), its entry in the site's
 * `config/hata.php` → `content.types` (the file is published first when the site has none, and keeps Hata's own
 * types in its list), and its lines in the site's `lang/<locale>/content.php` and `permissions.php` for every
 * interface language (English text in each, to be translated; a missing file is created).
 *
 * The config and language files are edited as text by `ConfigFileEdits` (the type list is the `types` section
 * inside the `content` one). A file that has another shape is left alone, and so is one that no longer loads with
 * the new lines; the lines are returned to be added by hand.
 */
class ContentTypeGenerator
{
    private const string TYPES_NAMESPACE = 'App\\ContentTypes';

    private readonly string $typesPath;

    private readonly string $langPath;

    private readonly string $configFile;

    private readonly ConfigFileEdits $files;

    public function __construct(
        private readonly ContentTypes $types,
        private readonly ReservedSlugs $reserved,
        private readonly LanguageCatalog $catalog,
        private readonly PermissionRegistry $permissions,
        ?string $typesPath = null,
        ?string $langPath = null,
        ?string $configFile = null,
    ) {
        $this->typesPath = $typesPath ?? app_path('ContentTypes');
        $this->langPath = $langPath ?? lang_path();
        $this->configFile = $configFile ?? config_path('hata.php');
        $this->files = new ConfigFileEdits;
    }

    /**
     * @param  string  $name  The plural name of the type, such as `Posts` or `CaseStudies`.
     * @param  string|null  $key  The stored type, admin address segment and permission group; the name in kebab case by default.
     * @param  string|null  $base  The first segment of the public address; the key by default. None for a block type.
     * @param  bool  $block  Write a block type (`BlockType`): flat, with no public address.
     *
     * @throws InvalidArgumentException when the name, key, base or icon is unusable or already taken, or a block
     *                                  type is given a base or a tree
     */
    public function generate(string $name, ?string $key = null, ?string $base = null, bool $hierarchical = false, string $icon = 'document-text', bool $block = false): GeneratedContentType
    {
        if ($block && ($base !== null || $hierarchical)) {
            throw new InvalidArgumentException('A block type has no public address and no tree: leave out --base and --tree.');
        }

        $studly = Str::studly(preg_replace('/Type\z/', '', trim($name)) ?? '');

        if (preg_match('/\A[A-Z][A-Za-z0-9]*\z/', $studly) !== 1) {
            throw new InvalidArgumentException("The name [{$name}] cannot be a class name. Use a plural name such as Posts.");
        }

        $words = $this->words($studly);
        $key ??= implode('-', $words);
        $base ??= $block ? null : str_replace('_', '-', $key);
        $class = $studly.'Type';
        $classFile = $this->typesPath.'/'.$class.'.php';

        $this->assertUsable($key, $base, $icon, $classFile);

        $plural = Str::plural(Str::singular(implode(' ', $words)));
        $edits = $this->edits($key, $class, Str::singular($plural), $plural, $hierarchical);

        $originals = [];
        $created = [];
        $updated = [];
        $manual = [];

        try {
            $this->ensureFiles($edits, $created);
            File::ensureDirectoryExists($this->typesPath);
            File::put($classFile, $block ? $this->blockClassSource($class, $key, $icon) : $this->classSource($class, $key, $base, $hierarchical, $icon));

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
        $fqcn = self::TYPES_NAMESPACE.'\\'.$class;

        return new GeneratedContentType($key, $fqcn, $classFile, $updated, $manual, $created);
    }

    /**
     * The lowercase words of a class name, split where a capital follows a lowercase letter or a digit, so an
     * acronym stays one word (`CaseStudies` → case, studies; `FAQs` → faqs).
     *
     * @return list<string>
     */
    private function words(string $studly): array
    {
        return array_map(Str::lower(...), preg_split('/(?<=[a-z0-9])(?=[A-Z])/', $studly) ?: [$studly]);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertUsable(string $key, ?string $base, string $icon, string $classFile): void
    {
        if (preg_match('/\A[a-z0-9_-]+\z/', $key) !== 1) {
            throw new InvalidArgumentException("The key [{$key}] may contain only lowercase Latin letters, digits, hyphens and underscores.");
        }

        if ($this->types->find($key) !== null) {
            throw new InvalidArgumentException("The content type [{$key}] is already registered.");
        }

        if (array_key_exists($key, $this->permissions->groups())) {
            throw new InvalidArgumentException("The key [{$key}] is already a permission group; the type would share its permissions.");
        }

        if (File::exists($classFile)) {
            throw new InvalidArgumentException("The file [{$classFile}] already exists.");
        }

        if ($base !== null) {
            $this->assertUsableBase($base);
        }

        if (preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $icon) !== 1 || ! $this->hasIcon($icon)) {
            throw new InvalidArgumentException("The icon [{$icon}] is not an icon of the admin, such as document-text.");
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertUsableBase(string $base): void
    {
        if (preg_match(EntrySlug::FORMAT, $base) !== 1) {
            throw new InvalidArgumentException("The base [{$base}] must be one address segment of lowercase Latin letters, digits and single hyphens.");
        }

        if ($this->reserved->contains($base)) {
            throw new InvalidArgumentException("The base [{$base}] is reserved (a language code, a service address or a public file).");
        }

        foreach ($this->types->all() as $type) {
            foreach ($this->catalog->codes() as $locale) {
                if ($type->base($locale) === $base) {
                    throw new InvalidArgumentException("The base [{$base}] is already used by the content type [{$type->key()}].");
                }
            }
        }

        if ($this->isAddressOfRecord($base)) {
            throw new InvalidArgumentException("The base [{$base}] is the address of an existing record, which the type would hide. Choose another base.");
        }
    }

    /**
     * Whether Flux has the icon, among its own or the project's (`resources/views/flux/icon`). The sidebar renders
     * a type's icon on every admin page, and a missing one fails them all.
     */
    private function hasIcon(string $icon): bool
    {
        foreach (Blade::getAnonymousComponentPaths() as $components) {
            if ($components['prefix'] === 'flux' && File::isFile("{$components['path']}/icon/{$icon}.blade.php")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a record (trashed ones included, their paths stay reserved) of a type with no base sits at the
     * top of the address under this name: the router resolves a type's base first, so the record and everything
     * under it would stop opening. A database that cannot be asked (not migrated yet) has no such record.
     */
    private function isAddressOfRecord(string $base): bool
    {
        $atRoot = [];

        foreach ($this->types->all() as $type) {
            // A block type has no base but no addresses either: its paths are internal.
            if (! $type->routable()) {
                continue;
            }

            foreach ($this->catalog->codes() as $locale) {
                if ($type->base($locale) === null) {
                    $atRoot[] = $type->key();

                    break;
                }
            }
        }

        try {
            return $atRoot !== [] && Entry::withTrashed()->whereIn('type', $atRoot)->where('path', $base)->exists();
        } catch (QueryException) {
            return false;
        }
    }

    /**
     * The edits to the config and language files: where the lines go and how to tell that they arrived.
     *
     * @return list<array{file: string, lines: string, inserts: list<array{section: string|null, lines: string, parent?: string}>, import: string|null, expect: string, contains: string|null}>
     */
    private function edits(string $key, string $class, string $singular, string $plural, bool $hierarchical): array
    {
        $fqcn = self::TYPES_NAMESPACE.'\\'.$class;
        $configLine = "            {$class}::class,\n";

        $edits = [[
            'file' => $this->configFile,
            'lines' => "use {$fqcn};\n\n'types' => [\n{$configLine}],\n",
            'inserts' => [['section' => 'types', 'lines' => $configLine, 'parent' => 'content']],
            'import' => $fqcn,
            'expect' => 'content.types',
            'contains' => $fqcn,
        ]];

        $content = $this->contentLines($key, $singular, $plural, $hierarchical);
        $group = '        '.$this->files->pair($key, Str::ucfirst($plural))."\n";
        $items = $this->permissionLines($key, $plural);

        foreach (array_keys((array) config('hata.admin.interface_locales')) as $locale) {
            $directory = $this->langPath.'/'.$locale;

            $edits[] = [
                'file' => $directory.'/content.php',
                'lines' => "'types' => [\n{$content}],\n",
                'inserts' => [['section' => 'types', 'lines' => $content]],
                'import' => null,
                'expect' => "types.{$key}.label",
                'contains' => null,
            ];

            $edits[] = [
                'file' => $directory.'/permissions.php',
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
     * Publishes the site's config when it has none (the file the `hata-config` tag copies) and creates the language
     * files that are missing, with the sections the edits add to. Every file made is listed in `$created`.
     *
     * @param  list<array{file: string, ...}>  $edits
     * @param  list<string>  $created
     */
    private function ensureFiles(array $edits, array &$created): void
    {
        if (! File::exists($this->configFile)) {
            File::ensureDirectoryExists(dirname($this->configFile));
            File::copy(Hata::path('config/hata.php'), $this->configFile);
            $created[] = $this->configFile;
        }

        foreach ($edits as $edit) {
            if (File::exists($edit['file']) || $edit['file'] === $this->configFile) {
                continue;
            }

            $sections = basename($edit['file']) === 'permissions.php' ? ['groups', 'items'] : ['types'];

            File::ensureDirectoryExists(dirname($edit['file']));
            File::put($edit['file'], "<?php\n\nreturn [\n".implode('', array_map(fn (string $section): string => "    '{$section}' => [\n    ],\n", $sections))."];\n");
            $created[] = $edit['file'];
        }
    }

    private function contentLines(string $key, string $singular, string $plural, bool $hierarchical): string
    {
        $description = 'The '.$plural.' of your site'.($hierarchical ? ', arranged in a tree.' : '.');

        return "        '{$key}' => [\n"
            .'            '.$this->files->pair('label', Str::ucfirst($singular))."\n"
            .'            '.$this->files->pair('plural', Str::ucfirst($plural))."\n"
            .'            '.$this->files->pair('description', $description)."\n"
            .'            '.$this->files->pair('new', 'New '.$singular)."\n"
            .'            '.$this->files->pair('create', 'Create '.$singular)."\n"
            ."        ],\n";
    }

    private function permissionLines(string $key, string $plural): string
    {
        return "        '{$key}' => [\n"
            .'            '.$this->files->pair('view', 'View '.$plural)."\n"
            .'            '.$this->files->pair('create', 'Create '.$plural)."\n"
            .'            '.$this->files->pair('edit', 'Edit and publish '.$plural)."\n"
            .'            '.$this->files->pair('delete', 'Move '.$plural.' to the trash and delete them')."\n"
            ."        ],\n";
    }

    private function blockClassSource(string $class, string $key, string $icon): string
    {
        $namespace = self::TYPES_NAMESPACE;

        return <<<PHP
            <?php

            namespace {$namespace};

            use Hata\Support\Content\BlockType;
            use Hata\Support\Content\Fields\Field;

            class {$class} extends BlockType
            {
                public function key(): string
                {
                    return '{$key}';
                }

                public function icon(): string
                {
                    return '{$icon}';
                }

                /**
                 * The block's fields, from `Hata\Support\Content\Fields` (`Text::make('subtitle')`); `->shared()`
                 * keeps one value for every language. Each label is `content.fields.<name>` in the language files.
                 *
                 * @return list<Field>
                 */
                public function fields(): array
                {
                    return [];
                }

                /**
                 * The parts of the common form this block does not use: 'body', 'image', 'publication', 'author',
                 * 'excerpt'. A block never has 'seo', and has no 'image' unless it is left out of this list.
                 *
                 * @return list<string>
                 */
                protected function without(): array
                {
                    return ['seo', 'image'];
                }
            }

            PHP;
    }

    private function classSource(string $class, string $key, string $base, bool $hierarchical, string $icon): string
    {
        $tree = $hierarchical ? 'true' : 'false';
        $namespace = self::TYPES_NAMESPACE;

        return <<<PHP
            <?php

            namespace {$namespace};

            use Hata\Support\Content\ContentType;
            use Hata\Support\Content\Fields\Field;

            class {$class} extends ContentType
            {
                public function key(): string
                {
                    return '{$key}';
                }

                public function icon(): string
                {
                    return '{$icon}';
                }

                public function hierarchical(): bool
                {
                    return {$tree};
                }

                /**
                 * The first segment of the public address. Return another slug for a language to translate it
                 * (`\$locale === 'uk' ? 'blog' : 'news'`).
                 */
                public function base(string \$locale): ?string
                {
                    return '{$base}';
                }

                /**
                 * The type's extra fields, from `Hata\Support\Content\Fields` (`Text::make('subtitle')`); `->shared()`
                 * keeps one value for every language. Each label is `content.fields.<name>` in the language files.
                 *
                 * @return list<Field>
                 */
                public function fields(): array
                {
                    return [];
                }

                /**
                 * The parts of the common form this type does not use: 'body', 'image', 'publication', 'author',
                 * 'excerpt', 'seo'. A part listed here leaves the form and is never written.
                 *
                 * @return list<string>
                 */
                protected function without(): array
                {
                    return [];
                }
            }

            PHP;
    }
}
