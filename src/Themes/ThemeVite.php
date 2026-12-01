<?php

namespace Hata\Themes;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;

/**
 * The tags of a theme's entries built by the site's Vite (`theme_vite()`). While the dev server runs, or the build's
 * manifest holds every entry, Laravel's Vite prints them. Otherwise (not built yet, `public/build` not deployed) the
 * tags point at the copies a build leaves in the theme's `assets/build/` under the entry's name (`theme.css`,
 * `theme.js`), served as any theme asset, so the page never fails on a missing manifest entry and keeps its look. No
 * query; one manifest read per request.
 */
final class ThemeVite
{
    /**
     * @param  list<string>  $entries  paths inside the theme's folder, e.g. `resources/css/theme.css`
     */
    public static function tags(?ActiveTheme $theme, array $entries): HtmlString
    {
        if ($theme === null || $entries === []) {
            return new HtmlString('');
        }

        $folder = str_replace('\\', '/', $theme->manifest()->path);
        $inputs = self::inputs($folder, $entries);

        if ($inputs !== [] && (Vite::isRunningHot() || self::built($inputs))) {
            return Vite::__invoke($inputs);
        }

        $tags = '';

        foreach ($entries as $entry) {
            $isStyle = preg_match('/\.(css|scss|sass|less|pcss|styl)$/i', $entry) === 1;
            $copy = 'build/'.pathinfo($entry, PATHINFO_FILENAME).($isStyle ? '.css' : '.js');

            if (! is_file($folder.'/assets/'.$copy)) {
                continue;
            }

            $tags .= $isStyle
                ? '<link rel="stylesheet" href="'.e(theme_asset($copy)).'">'
                : '<script type="module" src="'.e(theme_asset($copy)).'"></script>';
        }

        return new HtmlString($tags);
    }

    /**
     * The entries as Vite knows them: paths from the site's root. None for a themes folder outside the site.
     *
     * @param  list<string>  $entries
     * @return list<string>
     */
    private static function inputs(string $folder, array $entries): array
    {
        $root = str_replace('\\', '/', rtrim(base_path(), '/\\')).'/';

        if (! str_starts_with($folder, $root)) {
            return [];
        }

        return array_map(fn (string $entry): string => substr($folder, strlen($root)).'/'.ltrim($entry, '/'), $entries);
    }

    /**
     * @param  list<string>  $inputs
     */
    private static function built(array $inputs): bool
    {
        $path = public_path('build/manifest.json');
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($manifest)) {
            return false;
        }

        return array_diff($inputs, array_keys($manifest)) === [];
    }
}
