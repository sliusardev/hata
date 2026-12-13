<?php

namespace Hata\Panels;

use Hata\Support\Localization\LanguageCatalog;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * The address prefix of a panel (the admin's is `hata.panel.path`). Validated while the routes are registered, so a
 * site with cached routes pays nothing per request; reads only config and the routes registered so far, no queries.
 */
final class PanelPath
{
    public const string PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /**
     * First segments that belong to Hata, Fortify, Livewire, Laravel or the web server and may be registered
     * after the panels' routes (so the registered-routes check cannot see them).
     *
     * @var list<string>
     */
    public const array TAKEN = [
        'login', 'logout', 'register', 'forgot-password', 'reset-password', 'two-factor-challenge', 'user',
        'email', 'confirm-password', 'passkeys', 'settings', 'dashboard', 'livewire', 'media', 'storage',
        'vendor', 'build', 'up', 'api', 'sanctum', 'index', 'robots', 'sitemap', 'favicon',
    ];

    /**
     * The admin's path as configured (`hata.panel.path`, `HATA_PANEL_PATH`), refused when it is not a string (an array,
     * null): only its type is checked here, `resolve()` checks the rest while the routes register.
     *
     * @throws InvalidArgumentException naming `HATA_PANEL_PATH` and the type
     */
    public static function configured(): string
    {
        $path = config('hata.panel.path');

        if (! is_string($path)) {
            throw self::refuse(get_debug_type($path), 'admin', 'it must be one segment of lowercase letters, digits and hyphens (such as "cp-7f3k"), not a value of that type');
        }

        return $path;
    }

    /**
     * The path, when the panel may use it: one segment of lowercase letters, digits and hyphens, not a content
     * language code or a language prefix variant, not a segment of `TAKEN`, and not the first segment of a route
     * registered so far other than the panel's own (named `<panel id>.*`). Another panel's path is `Panels`' check.
     *
     * @throws InvalidArgumentException naming the panel and the path (for the admin, `HATA_PANEL_PATH`)
     */
    public static function resolve(string $path, string $panelId): string
    {
        if (preg_match(self::PATTERN, $path) !== 1) {
            throw self::refuse($path, $panelId, 'it must be one segment of lowercase letters, digits and hyphens (such as "cp-7f3k")');
        }

        $catalog = app(LanguageCatalog::class);

        if ($catalog->has($path)) {
            throw self::refuse($path, $panelId, 'it is a content language code and would collide with /'.$path.'/…');
        }

        // Shipped in the catalogue or the site's own (`hata.content.prefixes`): the prefix route takes it too.
        if (in_array($path, array_merge(...array_values($catalog->variants())), true)) {
            throw self::refuse($path, $panelId, 'it is a language prefix variant and would collide with /'.$path.'/…');
        }

        if (in_array($path, self::TAKEN, true) || in_array($path, self::otherRouteSegments($panelId), true)) {
            throw self::refuse($path, $panelId, 'another route already uses it as its first segment');
        }

        return $path;
    }

    /**
     * The refusal of a path, naming the panel and the path; the admin's names its setting, `HATA_PANEL_PATH`.
     */
    public static function refuse(string $path, string $panelId, string $reason): InvalidArgumentException
    {
        if ($panelId === 'admin') {
            return new InvalidArgumentException(sprintf('HATA_PANEL_PATH (hata.panel.path) is invalid: "%s" is refused because %s.', $path, $reason));
        }

        return new InvalidArgumentException("The panel [{$panelId}] cannot use the path [{$path}]: {$reason}.");
    }

    /**
     * @return list<string>
     */
    private static function otherRouteSegments(string $panelId): array
    {
        $segments = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), "{$panelId}.")) {
                continue;   // the panel's own routes, when they are registered already
            }

            $segments[] = mb_strtolower(explode('/', trim($route->uri(), '/'))[0]);
        }

        return $segments;
    }
}
