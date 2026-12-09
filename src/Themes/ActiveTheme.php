<?php

namespace Hata\Themes;

use BadMethodCallException;
use Hata\Forms\Components\RichEditor;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Localization\ContentLocales;

/**
 * The theme put in use for this request, as its templates see it (`$theme`) and the `theme()` helper returns it.
 * The public methods of the theme's own class (the manifest's `class`) are called through it, so a view asks the
 * theme for its data with `$theme->latestPosts()` and the theme registers nothing.
 */
final class ActiveTheme
{
    /**
     * Rich text settings already rendered, by name and content language: a theme may read one in several partials.
     *
     * @var array<string, mixed>
     */
    private array $rendered = [];

    public function __construct(private readonly ThemeManifest $manifest, private readonly ?Theme $code = null) {}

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
     * table wrappers; one query only when it holds images), cleaned and rendered once per request and language: this
     * object lives as long as the scoped Themes that put the theme in use.
     */
    public function setting(string $name, mixed $default = null): mixed
    {
        if (! $this->manifest->setting($name) instanceof RichEditor) {
            return app(ThemeSettings::class)->get($this->manifest, $name) ?? $default;
        }

        $key = $name."\0".app(ContentLocales::class)->current()->code;

        if (! array_key_exists($key, $this->rendered)) {
            $value = app(ThemeSettings::class)->get($this->manifest, $name);
            $this->rendered[$key] = is_string($value) ? app(BodyRenderer::class)->render($value) : $value;
        }

        return $this->rendered[$key] ?? $default;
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
