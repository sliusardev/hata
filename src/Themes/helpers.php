<?php

use Hata\Blocks\Blocks;
use Hata\Content\ContentType;
use Hata\Forms\Components\Link;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\PublicRecords;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\Language;
use Hata\Support\Resources\PublicResourceRecords;
use Hata\Support\Seo\SiteName;
use Hata\Themes\ActiveTheme;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Hata\Themes\ThemeVite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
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

if (! function_exists('content_language')) {
    /**
     * The language of the page: `content_language()->hreflang()` and `->direction()` for a layout's `<html>`.
     */
    function content_language(): Language
    {
        return app(ContentLocales::class)->current();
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

if (! function_exists('theme_view')) {
    /**
     * The view a package's own public route draws: the theme's `$view` when the theme in use has one, else `$fallback`,
     * e.g. `return view(theme_view('shop.cart', 'hata-shop::cart'), $data);`.
     */
    function theme_view(string $view, string $fallback): string
    {
        return app(ThemeViews::class)->page($view, $fallback);
    }
}

if (! function_exists('theme_vite')) {
    /**
     * The tags of the theme's entries built by the site's Vite, e.g. `theme_vite('resources/css/theme.css',
     * 'resources/js/theme.js')`, with the copies in `assets/build/` as the fallback (see `ThemeVite`).
     */
    function theme_vite(string ...$entries): HtmlString
    {
        return ThemeVite::tags(theme(), array_values($entries));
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

if (! function_exists('block_fields')) {
    /**
     * The fields of the first block shown in a position, ready to print; empty when there is none.
     *
     * @return array<string, mixed>
     */
    function block_fields(string $position): array
    {
        return app(Blocks::class)->fieldsIn($position);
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

if (! function_exists('records')) {
    /**
     * The public records of a type in the page's language, their image loaded: `records('posts', limit: 3)` the
     * latest posts, `records('pages', template: 'contacts')->first()` the page of a template, `records('pages',
     * template: 'section', top: true)` the top pages of one. Newest first for a flat type, by address for a
     * hierarchical one (`newest:` decides otherwise); empty for a type that is switched off. One query, remembered
     * for the request, so a view may call it twice (`PublicRecords`).
     *
     * @return Collection<int, Entry>
     */
    function records(string $type, ?int $limit = null, ?string $template = null, bool $top = false, ?bool $newest = null): Collection
    {
        return app(PublicRecords::class)->list($type, $limit, $template, $top, $newest);
    }
}

if (! function_exists('resource_records')) {
    /**
     * The public records of a resource in the page's language, their image loaded (`$record->publicImage`):
     * `resource_records('equipment', 6)` the first six in the resource's `defaultSort()`, `resource_records('equipment',
     * 6, latest: true)` the six newest (by `published_at` for a `Publishable` model, else `created_at`, the key
     * breaking ties), `resource_records('equipment', under: $category)` those filed under a record. Only a resource with public pages (another one throws an
     * `InvalidArgumentException`), and only its records with an address; empty for a key no resource has. One query and one for the images, remembered for the request
     * (`PublicResourceRecords`).
     *
     * @return Collection<int, Model>
     */
    function resource_records(string $key, ?int $limit = null, ?Model $under = null, bool $latest = false): Collection
    {
        return app(PublicResourceRecords::class)->list($key, $limit, $under, $latest);
    }
}

if (! function_exists('content_type')) {
    /**
     * A content type that is switched on, for its labels (`content_type('posts')?->pluralModelLabel()`); null otherwise.
     */
    function content_type(string $key): ?ContentType
    {
        $types = app(ContentTypes::class);

        return $types->isActive($key) ? $types->get($key) : null;
    }
}

if (! function_exists('list_url')) {
    /**
     * The address of the public list of a content type or a resource in the page's language; null for one that is off
     * or has no list.
     */
    function list_url(string $type): ?string
    {
        return (content_type($type) ?? Link::linkableResources()[$type] ?? null)?->listUrl(content_language()->code);
    }
}

if (! function_exists('home_url')) {
    /**
     * The address of the home page in the page's language.
     */
    function home_url(): string
    {
        return app(ContentLocales::class)->route('home');
    }
}

if (! function_exists('site_name')) {
    /**
     * The site's name in the page's language (Site settings → Site; the default name where none is set for it).
     */
    function site_name(): string
    {
        return SiteName::current();
    }
}
