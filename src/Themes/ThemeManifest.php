<?php

namespace Hata\Themes;

use Hata\Forms\Components\Field;

/**
 * What a theme's `theme.php` declares, read by `ThemeRepository`. A broken theme (its manifest threw or has the wrong
 * shape) keeps only its key, path and name, with the reason in `broken`.
 */
final readonly class ThemeManifest
{
    /**
     * @param  class-string<Theme>|null  $class  the class that boots the theme, as written (checked only when the theme
     *                                           is put in use, since its autoloader is registered only then)
     * @param  array<string, array{label: string, types: list<string>|null}>  $templates  what an editor may pick for a
     *                                                                                    record; `types` null = every type
     * @param  list<Field>  $settings  every field, in the order declared (across the tabs)
     * @param  array<string, array{label: string, icon: string|null, fields: list<string>}>  $settingTabs  the tabs
     *                                                                                                     in order, each with its fields' names; empty when the manifest lists its fields without tabs
     * @param  string|null  $broken  why the theme cannot be used, null when it can
     * @param  array<string, string>  $positions  the places where blocks may go, key => label as written (a literal or a
     *                                            `theme::group.key`; `positionLabels()` gives them for display)
     * @param  array<string, int>  $positionMenuDepths  how many levels of a menu block the theme draws in a position,
     *                                                  for the positions that declare it (`menuDepth`)
     */
    public function __construct(
        public string $key,
        public string $path,
        public string $name,
        public ?string $description = null,
        public ?string $version = null,
        public ?string $author = null,
        public ?string $screenshot = null,
        public ?string $class = null,
        public array $templates = [],
        public array $settings = [],
        public ?string $broken = null,
        public array $settingTabs = [],
        public array $positions = [],
        public array $positionMenuDepths = [],
    ) {}

    /**
     * How many levels of a menu block the theme draws in the position, or null when it declares none (or has no such
     * position): the menu field's own depth applies.
     */
    public function menuDepthOf(string $position): ?int
    {
        return $this->positionMenuDepths[$position] ?? null;
    }

    public static function broken(string $key, string $path, string $reason, ?string $name = null): self
    {
        return new self(key: $key, path: $path, name: $name ?? $key, broken: $reason);
    }

    public function isBroken(): bool
    {
        return $this->broken !== null;
    }

    /**
     * The templates offered for one content type: those naming it and those meant for every type.
     *
     * @return array<string, string> key => label
     */
    public function templatesFor(string $typeKey): array
    {
        $templates = [];

        foreach ($this->templates as $key => $template) {
            if ($template['types'] === null || in_array($typeKey, $template['types'], true)) {
                $templates[$key] = $template['label'];
            }
        }

        return $templates;
    }

    /**
     * The fields of one tab, in their order; every field when the manifest has no tabs; none for an unknown tab.
     *
     * @return list<Field>
     */
    public function settingsOf(?string $tab): array
    {
        if ($this->settingTabs === []) {
            return $this->settings;
        }

        $names = $this->settingTabs[$tab ?? '']['fields'] ?? [];

        return array_values(array_filter($this->settings, fn (Field $field): bool => in_array($field->name, $names, true)));
    }

    /**
     * The positions with their labels in the interface language, read from the theme's own lang files as its name and
     * its settings tabs are; pass the page's `ThemeTexts` to share what it has read. A position key may be numeric, as
     * PHP stores `'2024'` as an int key.
     *
     * @return array<string, string> key => label
     */
    public function positionLabels(ThemeTexts $texts = new ThemeTexts): array
    {
        return array_map(fn (string $label): string => (string) $texts->text($this, $label), $this->positions);
    }

    public function setting(string $name): ?Field
    {
        foreach ($this->settings as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }
}
