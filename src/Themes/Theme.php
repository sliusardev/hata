<?php

namespace Hata\Themes;

/**
 * The class a theme's manifest may name in `class`: built with the theme's manifest once per request, when the theme
 * is put in use. Its public methods are the theme's own data for its views, called as `$theme->method()` (see
 * `ActiveTheme`), so a query runs only when a view that prints its result is drawn. boot() is for the rare theme
 * that must register something with the framework.
 */
abstract class Theme
{
    public function __construct(public readonly ThemeManifest $manifest) {}

    public function boot(): void {}
}
