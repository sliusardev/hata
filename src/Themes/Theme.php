<?php

namespace Hata\Themes;

/**
 * The class a theme's manifest may name in `class`: built with the theme's manifest and booted once per request
 * when the theme is put in use. A theme registers its view composers in boot(), so its data is read only when the
 * template that needs it is drawn.
 */
abstract class Theme
{
    public function __construct(public readonly ThemeManifest $manifest) {}

    public function boot(): void {}
}
