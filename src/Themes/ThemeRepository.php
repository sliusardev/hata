<?php

namespace Hata\Themes;

use Hata\Forms\Components\Field;
use Hata\Forms\FormPlace;
use Hata\Models\BlockPlacement;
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
            [$settings, $settingTabs] = $this->settings($manifest['settings'] ?? []);
            [$positions, $menuDepths] = $this->positions($manifest['positions'] ?? []);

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
                settings: $settings,
                settingTabs: $settingTabs,
                positions: $positions,
                positionMenuDepths: $menuDepths,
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
     * The places where blocks may go: a map of position key => label, or key => `['label' => …, 'menuDepth' => n]`
     * where the theme draws a menu block's items `n` levels deep (1 or more); keys under the placement rule
     * (`BlockPlacement::POSITION_PATTERN`, at most `POSITION_MAX` characters). No cap on their number, as for templates.
     *
     * @return array{0: array<string, string>, 1: array<string, int>} the labels, and the menu depths declared
     */
    private function positions(mixed $positions): array
    {
        if (! is_array($positions) || ($positions !== [] && array_is_list($positions))) {
            throw new InvalidArgumentException('"positions" must be a map of key => label.');
        }

        $read = [];
        $depths = [];

        foreach ($positions as $key => $label) {
            // PHP stores a numeric string key such as '2024' as an int
            $key = (string) $key;

            if (preg_match(BlockPlacement::POSITION_PATTERN, $key) !== 1) {
                throw new InvalidArgumentException("positions: \"{$key}\" is not a key (lowercase letters, digits, hyphens and underscores).");
            }

            if (strlen($key) > BlockPlacement::POSITION_MAX) {
                throw new InvalidArgumentException("positions: \"{$key}\" is longer than ".BlockPlacement::POSITION_MAX.' characters.');
            }

            if (is_array($label)) {
                $unknown = array_diff(array_map(strval(...), array_keys($label)), ['label', 'menuDepth']);

                if ($unknown !== []) {
                    throw new InvalidArgumentException("positions: \"{$key}\" has an unknown entry \"".reset($unknown).'" (it takes "label" and "menuDepth").');
                }

                $depth = $label['menuDepth'] ?? null;

                if ($depth !== null && (! is_int($depth) || $depth < 1)) {
                    throw new InvalidArgumentException("positions: the \"menuDepth\" of \"{$key}\" must be a whole number of 1 or more.");
                }

                if ($depth !== null) {
                    $depths[$key] = $depth;
                }

                $label = $label['label'] ?? null;
            }

            if (! is_string($label) || trim($label) === '') {
                throw new InvalidArgumentException("positions: \"{$key}\" needs a label string.");
            }

            $read[$key] = $label;
        }

        return [$read, $depths];
    }

    /**
     * The settings: a list of fields (one form, no tabs), or a map of tabs `key => [label, icon, fields]`. Field names
     * are unique across the tabs, since every field shares the theme's one settings row.
     *
     * @return array{0: list<Field>, 1: array<string, array{label: string, icon: string|null, fields: list<string>}>}
     */
    private function settings(mixed $settings): array
    {
        if (! is_array($settings)) {
            throw new InvalidArgumentException('"settings" must be a list of fields or a map of tabs.');
        }

        $names = [];

        if (array_is_list($settings)) {
            if (array_filter($settings, fn (mixed $entry): bool => is_array($entry)) !== []) {
                throw new InvalidArgumentException('settings: a list must hold only fields; tabs need string keys.');
            }

            return [$this->fields($settings, 'settings', $names), []];
        }

        $fields = [];
        $tabs = [];

        foreach ($settings as $key => $tab) {
            // PHP stores a numeric string key such as '2024' as an int
            $key = (string) $key;

            if (! $this->isKey($key)) {
                throw new InvalidArgumentException("settings: the tab \"{$key}\" is not a key (lowercase letters, digits and hyphens).");
            }

            if (! is_array($tab)) {
                throw new InvalidArgumentException("settings: the tab \"{$key}\" must be an array of label, icon and fields.");
            }

            $label = $tab['label'] ?? null;

            if (! is_string($label) || trim($label) === '') {
                throw new InvalidArgumentException("settings: the tab \"{$key}\" needs a \"label\" string.");
            }

            $icon = $tab['icon'] ?? null;

            if ($icon !== null && (! is_string($icon) || ! $this->isKey($icon))) {
                throw new InvalidArgumentException("settings: the \"icon\" of the tab \"{$key}\" must be an icon name (lowercase letters, digits and hyphens).");
            }

            $tabFields = $tab['fields'] ?? null;

            if (! is_array($tabFields) || ! array_is_list($tabFields) || $tabFields === []) {
                throw new InvalidArgumentException("settings: the tab \"{$key}\" needs \"fields\", a list of at least one field.");
            }

            $tabFields = $this->fields($tabFields, "settings: the tab \"{$key}\"", $names);
            $fields = [...$fields, ...$tabFields];
            $tabs[$key] = [
                'label' => $label,
                'icon' => $icon,
                'fields' => array_map(fn (Field $field): string => $field->name, $tabFields),
            ];
        }

        return [$fields, $tabs];
    }

    /**
     * @param  list<mixed>  $fields
     * @param  array<string, true>  $names  the names taken so far, across every tab
     * @return list<Field>
     */
    private function fields(array $fields, string $where, array &$names): array
    {
        foreach ($fields as $index => $field) {
            if (! $field instanceof Field) {
                throw new InvalidArgumentException("{$where}: entry {$index} is not a field (".Field::class.').');
            }

            $problem = $field->problemIn(FormPlace::ThemeSettings);

            if ($problem !== null) {
                throw new InvalidArgumentException("{$where}: the field \"{$field->name}\" {$problem}");
            }

            if (! $field->usableInThemeSettings()) {
                throw new InvalidArgumentException("{$where}: the field \"{$field->name}\" cannot be a theme setting (".class_basename($field).' holds rows, links or no value, which the settings page cannot edit).');
            }

            if (isset($names[$field->name])) {
                throw new InvalidArgumentException("settings: the name \"{$field->name}\" is used twice.");
            }

            $names[$field->name] = true;
        }

        /** @var list<Field> $fields */
        return $fields;
    }

    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
