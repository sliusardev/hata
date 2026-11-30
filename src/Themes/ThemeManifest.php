<?php

namespace Hata\Themes;

use Hata\Support\Content\Fields\Field;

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
     * @param  list<Field>  $settings
     * @param  string|null  $broken  why the theme cannot be used, null when it can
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
    ) {}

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
