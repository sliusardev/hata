<?php

namespace Hata\Themes;

use BadMethodCallException;
use Hata\Forms\Components\RichEditor;
use Hata\Support\Content\BodyRenderer;

/**
 * The theme put in use for this request, as its templates see it (`$theme`) and the `theme()` helper returns it.
 * The public methods of the theme's own class (the manifest's `class`) are called through it, so a view asks the
 * theme for its data with `$theme->latestPosts()` and the theme registers nothing.
 */
final readonly class ActiveTheme
{
    public function __construct(private ThemeManifest $manifest, private ?Theme $code = null) {}

    /**
     * A method of the theme's own class.
     *
     * @param  array<array-key, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        if ($this->code === null || ! is_callable([$this->code, $method])) {
            throw new BadMethodCallException("The theme \"{$this->manifest->key}\" has no method {$method}().");
        }

        return $this->code->{$method}(...$arguments);
    }

    public function key(): string
    {
        return $this->manifest->key;
    }

    public function manifest(): ThemeManifest
    {
        return $this->manifest;
    }

    /**
     * One of the theme's settings (a translatable one in the current content language, else the default language's);
     * the default when it is not stored or not declared. Read from the settings already loaded: no query. A rich text
     * setting comes ready to print, through BodyRenderer (an `HtmlString` with its images' addresses, video players and
     * table wrappers; one query only when it holds images).
     */
    public function setting(string $name, mixed $default = null): mixed
    {
        $value = app(ThemeSettings::class)->get($this->manifest, $name);

        if (is_string($value) && $this->manifest->setting($name) instanceof RichEditor) {
            return app(BodyRenderer::class)->render($value);
        }

        return $value ?? $default;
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
