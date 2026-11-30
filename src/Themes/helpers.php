<?php

use Hata\Themes\ActiveTheme;
use Hata\Themes\Themes;

if (! function_exists('theme')) {
    /**
     * Without an argument the theme in use (null without one); with a name, that setting of the theme in use, or the
     * default.
     */
    function theme(?string $setting = null, mixed $default = null): mixed
    {
        $theme = app(Themes::class)->inUse();

        if ($setting === null) {
            return $theme;
        }

        return $theme instanceof ActiveTheme ? $theme->setting($setting, $default) : $default;
    }
}

if (! function_exists('theme_asset')) {
    /**
     * The address of a file in the `assets/` of the theme in use; '' without a theme.
     */
    function theme_asset(string $path): string
    {
        return app(Themes::class)->inUse()?->asset($path) ?? '';
    }
}
