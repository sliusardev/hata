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
     * The address of a file in the theme's `assets/`: `/themes/<key>/<path>?v=<the file's mtime>`, answered by the
     * web server through the `public/themes/<key>` link or by the `theme.asset` route. A missing file gets no `?v=`
     * (and no error). One `filemtime` per call, no query.
     */
    public function asset(string $path): string
    {
        $path = ltrim($path, '/');

        if ($path === '') {
            return url('themes/'.$this->manifest->key);
        }

        $file = $this->manifest->path.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.$path;
        $mtime = ! str_contains($path, "\0") && is_file($file) ? filemtime($file) : false;

        return route('theme.asset', [
            'key' => $this->manifest->key,
            'path' => $path,
            ...($mtime === false ? [] : ['v' => $mtime]),
        ]);
    }
}
