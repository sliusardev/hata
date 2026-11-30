<?php

namespace Hata\Themes;

use Hata\Http\Middleware\SetContentLocale;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Seo\PageMeta;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use WeakMap;

/**
 * Public error pages drawn with the theme in use: an HTTP exception on a public address is answered with
 * `theme::errors.<status>` when the theme has it (ThemeViews::error()), else Laravel's own page. Registered as a
 * renderer on the exception handler, so it answers wherever the exception was thrown: before the session
 * (LookUpContent's 404 and the router's own miss, with no session started and no cookie set) or after it.
 *
 * Only for a GET or HEAD that does not expect JSON, on a public address: the route matched is one of
 * Route::localized() (or none matched), and the first segment of the path is not one of a route that is not public
 * (the admin path, `settings`, the sign-in pages, Livewire, the media and theme asset routes, the sitemap...), which
 * the content route's wildcard would otherwise take (`/admin/nope`). A theme view that throws is logged once and
 * the page is Laravel's own, with the same status. Without a theme, or with one that has no view for the status, it
 * costs a route check and a `view()->exists()` at most.
 */
final class ThemeErrorPages
{
    /**
     * The first path segments of the routes that are not public, per route collection (they never change while it
     * lives), so a stream of 404s from a bot reads the routes once per process.
     *
     * @var WeakMap<RouteCollectionInterface, array<string, true>>|null
     */
    private static ?WeakMap $reserved = null;

    /**
     * The theme's page for the exception, or null for Laravel's own.
     */
    public static function render(HttpExceptionInterface $e, Request $request): ?Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || $request->expectsJson() || ! self::onPublicRoute($request)) {
            return null;
        }

        $status = $e->getStatusCode();

        // resolved here, not held: the theme and its views are scoped to the request
        $view = app(ThemeViews::class)->error($status);

        // the segment check reads the routes, so it runs last: never on a site without a theme or a theme without
        // a view for the status
        if ($view === null || self::underReservedSegment($request)) {
            return null;
        }

        self::setContentLanguage($request);

        // an error page is never indexed, and the head then prints no sharing tags (no share image to look up)
        app(PageMeta::class)->setNoindex();

        try {
            // Response::setContent() renders the view at once, so a failure surfaces here
            return response()->view($view, [
                'status' => $status,
                'message' => $e->getMessage(),
                'exception' => $e,
                'errors' => new ViewErrorBag,
            ], $status, $e->getHeaders());
        } catch (Throwable $failure) {
            app(Themes::class)->renderFailed($view, $failure);

            return null;
        }
    }

    /**
     * The route matched is one of Route::localized(), or none matched.
     */
    private static function onPublicRoute(Request $request): bool
    {
        $route = $request->route();

        return ! $route instanceof Route || in_array(SetContentLocale::class, $route->middleware(), true);
    }

    /**
     * The path starts with the first segment of a route that is not public (`/admin/nope`, which the content route's
     * wildcard takes, or `/login/nope`, which no route takes).
     */
    private static function underReservedSegment(Request $request): bool
    {
        $segment = mb_strtolower(explode('/', trim($request->path(), '/'))[0]);

        return isset(self::reservedSegments()[$segment]);
    }

    /**
     * @return array<string, true>
     */
    private static function reservedSegments(): array
    {
        $routes = Router::getRoutes();
        self::$reserved ??= new WeakMap;

        if (isset(self::$reserved[$routes])) {
            return self::$reserved[$routes];
        }

        $segments = [
            mb_strtolower((string) config('hata.admin.path')) => true,
            'settings' => true,
        ];

        foreach ($routes->getRoutes() as $route) {
            if (in_array(SetContentLocale::class, $route->middleware(), true)) {
                continue;
            }

            $segment = explode('/', trim($route->uri(), '/'))[0];

            if ($segment !== '' && ! str_starts_with($segment, '{')) {
                $segments[mb_strtolower($segment)] = true;
            }
        }

        return self::$reserved[$routes] = $segments;
    }

    /**
     * The content language of the address, as SetContentLocale decides it, when that middleware has not run: a
     * 404 answered before the session (LookUpContent) or by the router, which matched no route. A language that is
     * off or not added is the default language here (the page is a 404 either way).
     */
    private static function setContentLanguage(Request $request): void
    {
        $route = $request->route();

        // SetContentLocale forgets the `locale` parameter once it has run on a prefixed route
        if ($route instanceof Route && str_starts_with((string) $route->getName(), ContentLocales::ROUTE_PREFIX) && ! $route->hasParameter('locale')) {
            return;
        }

        if ($route instanceof Route) {
            $prefix = $route->parameter('locale');
        } else {
            $segment = explode('/', trim($request->path(), '/'))[0];
            $prefix = app(LanguageCatalog::class)->has($segment) ? $segment : null;
        }

        $locales = app(ContentLocales::class);
        $code = is_string($prefix) && $locales->isActive($prefix) ? $prefix : $locales->defaultCode();

        $locales->setCurrent($code);
        app()->setLocale($code);
        app('translator')->setFallback($locales->interfaceDefault());
    }
}
