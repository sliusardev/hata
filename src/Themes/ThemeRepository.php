<?php

namespace Hata\Themes;

use Hata\Support\Content\Fields\Field;
use InvalidArgumentException;
use Throwable;

/**
 * Reads the themes in `config('hata.themes.path')`: a theme is a folder whose name is a key and which holds a
 * `theme.php`. Each manifest is loaded in a guard of its own, so one that throws or has the wrong shape comes back
 * broken and never touches another theme; nothing but the manifest is loaded (no `functions.php`, `src/` or class).
 * Listing scans the folder, so it belongs on the admin's themes page, never on a public request.
 */
final class ThemeRepository
{
    /**
     * `D`: a trailing newline is not part of a key.
     */
    public const string KEY_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/D';

    /**
     * Manifests read in this process, by their folder (so a changed themes path reads again).
     *
     * @var array<string, ThemeManifest|null>
     */
    private array $found = [];

    public function isKey(mixed $key): bool
    {
        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /**
     * The theme's folder. Call it only with a key that passed `isKey()`.
     */
    public function path(string $key): string
    {
        return rtrim((string) config('hata.themes.path'), '/\\').DIRECTORY_SEPARATOR.$key;
    }

    /**
     * The theme of that key; null when the key is not a key or its folder holds no `theme.php`.
     */
    public function find(string $key): ?ThemeManifest
    {
        if (! $this->isKey($key)) {
            return null;
        }

        $path = $this->path($key);

        if (! array_key_exists($path, $this->found)) {
            $this->found[$path] = is_file($path.DIRECTORY_SEPARATOR.'theme.php') ? $this->load($key, $path) : null;
        }

        return $this->found[$path];
    }

    /**
     * Every theme of the folder, broken ones included, sorted by name.
     *
     * @return list<ThemeManifest>
     */
    public function all(): array
    {
        $root = (string) config('hata.themes.path');
        $entries = is_dir($root) ? scandir($root) : false;
        $themes = [];

        foreach ($entries === false ? [] : $entries as $entry) {
            if ($this->isKey($entry) && is_dir($this->path($entry)) && ($theme = $this->find($entry)) !== null) {
                $themes[] = $theme;
            }
        }

        usort($themes, fn (ThemeManifest $a, ThemeManifest $b): int => [mb_strtolower($a->name), $a->key] <=> [mb_strtolower($b->name), $b->key]);

        return $themes;
    }

    private function load(string $key, string $path): ThemeManifest
    {
        // whatever the manifest prints is dropped, so it never lands in the page that lists the themes
        $level = ob_get_level();
        ob_start();

        try {
            $manifest = (static fn (string $file): mixed => require $file)($path.DIRECTORY_SEPARATOR.'theme.php');
        } catch (Throwable $e) {
            return ThemeManifest::broken($key, $path, $this->oneLine($e->getMessage()) ?: $e::class);
        } finally {
            // also the buffers a manifest opened and left open
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        if (! is_array($manifest)) {
            return ThemeManifest::broken($key, $path, 'theme.php must return an array.');
        }

        $name = $manifest['name'] ?? null;
        $name = is_string($name) && trim($name) !== '' ? trim($name) : $name;

        try {
            /** @var class-string<Theme>|null $class checked when the theme is put in use, once its autoloader is registered */
            $class = $this->optionalString($manifest, 'class');

            if ($name !== null && ! is_string($name)) {
                throw new InvalidArgumentException('"name" must be a string.');
            }

            return new ThemeManifest(
                key: $key,
                path: $path,
                name: $name === null || $name === '' ? $key : $name,
                description: $this->optionalString($manifest, 'description'),
                version: $this->optionalString($manifest, 'version'),
                author: $this->optionalString($manifest, 'author'),
                screenshot: $this->optionalString($manifest, 'screenshot'),
                class: $class,
                templates: $this->templates($manifest['templates'] ?? []),
                settings: $this->settings($manifest['settings'] ?? []),
            );
        } catch (InvalidArgumentException $e) {
            return ThemeManifest::broken($key, $path, $e->getMessage(), is_string($name) && $name !== '' ? $name : null);
        }
    }

    /**
     * @param  array<mixed>  $manifest
     */
    private function optionalString(array $manifest, string $entry): ?string
    {
        $value = $manifest[$entry] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException("\"{$entry}\" must be a string.");
        }

        return $value === null || trim($value) === '' ? null : $value;
    }

    /**
     * @return array<string, array{label: string, types: list<string>|null}>
     */
    private function templates(mixed $templates): array
    {
        if (! is_array($templates)) {
            throw new InvalidArgumentException('"templates" must be an array of key => [label, types].');
        }

        $read = [];

        foreach ($templates as $key => $template) {
            // PHP stores a numeric string key such as '2024' as an int
            $key = (string) $key;

            if (! $this->isKey($key)) {
                throw new InvalidArgumentException("templates: \"{$key}\" is not a key (lowercase letters, digits and hyphens).");
            }

            $label = is_array($template) ? ($template['label'] ?? null) : null;

            if (! is_string($label) || trim($label) === '') {
                throw new InvalidArgumentException("templates: \"{$key}\" needs a \"label\" string.");
            }

            $types = $template['types'] ?? null;

            if ($types !== null && (! is_array($types) || ! array_is_list($types) || array_filter($types, fn (mixed $type): bool => ! is_string($type)) !== [])) {
                throw new InvalidArgumentException("templates: the \"types\" of \"{$key}\" must be a list of content type keys.");
            }

            /** @var list<string>|null $types */
            $read[$key] = ['label' => $label, 'types' => $types];
        }

        return $read;
    }

    /**
     * @return list<Field>
     */
    private function settings(mixed $settings): array
    {
        if (! is_array($settings) || ! array_is_list($settings)) {
            throw new InvalidArgumentException('"settings" must be a list of fields.');
        }

        $names = [];

        foreach ($settings as $index => $field) {
            if (! $field instanceof Field) {
                throw new InvalidArgumentException("settings: entry {$index} is not a field (".Field::class.').');
            }

            if (isset($names[$field->name])) {
                throw new InvalidArgumentException("settings: the name \"{$field->name}\" is used twice.");
            }

            $names[$field->name] = true;
        }

        return $settings;
    }

    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
