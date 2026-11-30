<?php

namespace Hata\Themes;

/**
 * The theme put in use for this request, as its templates see it (`$theme`) and the `theme()` helper returns it.
 */
final readonly class ActiveTheme
{
    public function __construct(private ThemeManifest $manifest) {}

    public function key(): string
    {
        return $this->manifest->key;
    }

    public function manifest(): ThemeManifest
    {
        return $this->manifest;
    }

    /**
     * One of the theme's settings; the default until theme settings are stored.
     */
    public function setting(string $name, mixed $default = null): mixed
    {
        return $default;
    }

    /**
     * The address of a file in the theme's `assets/`.
     */
    public function asset(string $path): string
    {
        return '/themes/'.$this->manifest->key.'/'.ltrim($path, '/');
    }
}
