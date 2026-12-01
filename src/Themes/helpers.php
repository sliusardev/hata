<?php

use Hata\Blocks\Blocks;
use Hata\Models\Entry;
use Hata\Themes\ActiveTheme;
use Hata\Themes\Themes;
use Illuminate\Support\HtmlString;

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

if (! function_exists('blocks')) {
    /**
     * The blocks of a position of the theme in use, drawn (what `@hataBlocks('footer')` prints); empty when none
     * shows.
     */
    function blocks(string $position): HtmlString
    {
        return app(Blocks::class)->render($position);
    }
}

if (! function_exists('blocks_in')) {
    /**
     * The blocks shown in a position, in order, for a theme that draws them itself (with
     * `app(Hata\Blocks\Blocks::class)->fields($block)` and `->body($block)`).
     *
     * @return list<Entry>
     */
    function blocks_in(string $position): array
    {
        return app(Blocks::class)->in($position);
    }
}
