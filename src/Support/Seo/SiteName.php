<?php

namespace Hata\Support\Seo;

use Hata\Support\Localization\ContentLocales;

/**
 * The site's name in a content language: the name chosen for that language in Site settings (`site_names`, config
 * `hata.seo.site_names`), else the default one (`site_name`, `app.name`), which the admin, the sign-in pages and the
 * emails keep using. Public pages and themes print it through `SiteName::current()` or the theme helper `site_name()`.
 *
 * Cost: none; the settings are already applied to config for the request.
 */
final class SiteName
{
    /**
     * The name in the given content language, or in this request's (the address's on a public page, the default one
     * elsewhere).
     */
    public static function for(?string $locale = null): string
    {
        $locale ??= app(ContentLocales::class)->current()->code;
        $names = config('hata.seo.site_names');
        $name = is_array($names) ? ($names[$locale] ?? null) : null;

        return is_string($name) && trim($name) !== '' ? $name : (string) config('app.name');
    }

    /**
     * The name in this request's content language.
     */
    public static function current(): string
    {
        return self::for();
    }
}
