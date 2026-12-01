<?php

namespace Hata\Themes;

use Hata\Blocks\BlockContext;
use Hata\Http\Middleware\SetContentLocale;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Seo\PageMeta;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Public error pages drawn with the theme in use: an HTTP exception on a public address is answered with
 * `theme::errors.<status>` when the theme has it (ThemeViews::error()), else Laravel's own page; any other exception
 * there is answered with `theme::errors.500` while `app.debug` is off. Registered as a
 * renderer on the exception handler, so it answers wherever the exception was thrown: before the session
 * (LookUpContent's 404 and the router's own miss, with no session started and no cookie set) or after it.
 *
 * Decided in constant time, in this order: a GET or HEAD that does not expect JSON; the first path segment is not the
 * admin path or one of RESERVED_SEGMENTS and the last does not name a static file (STATIC_EXTENSIONS) (checked before the theme is decided, so such a miss never boots it); the
 * route matched, if any, carries SetContentLocale (a Route::localized() route); the theme in use has the view. A
 * theme view that throws is logged once and the page is Laravel's own, with the same status.
 */
final class ThemeErrorPages
{
    /**
     * First path segments of Hata's and Fortify's own non-public addresses, which the content route's wildcard or no
     * route would otherwise leave to the theme (`/login/nope`, `/settings/nope`). A literal list, so no request reads
     * the route collection; a segment Fortify adds later only shows the theme's page there (cosmetic). Livewire's
     * prefix (`livewire-<hash>`) is matched by its start.
     */
    public const array RESERVED_SEGMENTS = [
        'settings',
        'login',
        'logout',
        'register',
        'forgot-password',
        'reset-password',
        'two-factor-challenge',
        'user',
        'confirm-password',
        'email',
        'dashboard',
        'media',
        'storage',
        'themes',
        'build',
        'vendor',
        'livewire',
        '.well-known',
    ];

    /**
     * The theme's page for the exception, or null for Laravel's own. An HTTP exception keeps its status; any other
     * exception is a server error, drawn as `errors/500` only while `app.debug` is off (with it on, Laravel's page
     * shows the error), and never for one Laravel answers in its own way (HTTP_CONTROL_FLOW). Reporting is not
     * touched: the handler reports an exception before it renders it. Whatever fails here leaves Laravel's page.
     */
    public static function render(Throwable $e, Request $request): ?Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || $request->expectsJson()
            || self::underReservedSegment($request) || ! self::onPublicRoute($request)) {
            return null;
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            // a 404's text may name a model class (ModelNotFoundException); other statuses keep the exception's
            // text, which is internal and a theme should print with care
            $message = $status === 404 ? '' : $e->getMessage();
            $exception = $e;
        } elseif (config('app.debug') || self::answeredByLaravel($e)) {
            return null;
        } else {
            $status = 500;
            $headers = [];
            // a server error's text is internal: never handed to the page
            $message = '';
            $exception = new HttpException(500, '', $e);
        }

        $view = null;

        try {
            // resolved here, not held: the theme and its views are scoped to the request
            $view = app(ThemeViews::class)->error($status);

            if ($view === null) {
                return null;
            }

            self::setContentLanguage($request);

            // only the blocks for every page show on an error page
            app(BlockContext::class)->forError();

            // an error page is never indexed, and the head then prints no sharing tags (no share image to look up)
            app(PageMeta::class)->setNoindex();

            // Response::setContent() renders the view at once, so a failure surfaces here
            $response = response()->view($view, [
                'status' => $status,
                'message' => $message,
                'exception' => $exception,
                'errors' => new ViewErrorBag,
            ], $status, $headers);

            // a previewed theme's page is one user's view of the site: never cached
            return app(Themes::class)->previewed() !== null ? $response->header('Cache-Control', 'no-store') : $response;
        } catch (Throwable $failure) {
            try {
                app(Themes::class)->renderFailed($view ?? 'theme::errors.'.$status, $failure);
            } catch (Throwable) {
                // Laravel's page either way
            }

            return null;
        }
    }

    /**
     * Exceptions the handler answers in its own way after the render callbacks (a redirect to the login, the
     * validation errors, a ready response). The ones Laravel maps to a status (ModelNotFoundException,
     * AuthorizationException, TokenMismatchException and the like) reach the callbacks already as HTTP exceptions.
     */
    private static function answeredByLaravel(Throwable $e): bool
    {
        return $e instanceof HttpResponseException
            || $e instanceof AuthenticationException
            || $e instanceof ValidationException;
    }

    /**
     * Extensions of static files: a missing asset (`/css/old.css`, `/favicon.png`) gets Laravel's page and never boots
     * the theme.
     */
    public const array STATIC_EXTENSIONS = [
        'css', 'js', 'mjs', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico',
        'woff', 'woff2', 'ttf', 'otf', 'eot', 'txt', 'xml', 'json',
    ];

    /**
     * The path starts with the admin path (custom or not) or a reserved segment, or its last segment names a static
     * file (STATIC_EXTENSIONS).
     */
    private static function underReservedSegment(Request $request): bool
    {
        $segments = explode('/', trim($request->path(), '/'));
        $segment = mb_strtolower($segments[0]);
        $extension = mb_strtolower(pathinfo(end($segments), PATHINFO_EXTENSION));

        return $segment === mb_strtolower((string) config('hata.admin.path'))
            || in_array($segment, self::RESERVED_SEGMENTS, true)
            || str_starts_with($segment, 'livewire-')
            || in_array($extension, self::STATIC_EXTENSIONS, true);
    }

    /**
     * No route matched, or the one matched is one of Route::localized() (a module's own route outside it is not
     * public here, named or not).
     */
    private static function onPublicRoute(Request $request): bool
    {
        $route = $request->route();

        return ! $route instanceof Route || in_array(SetContentLocale::class, $route->gatherMiddleware(), true);
    }

    /**
     * The content language of the address, as SetContentLocale decides it, when that middleware has not run: a
     * 404 answered before the session (LookUpContent) or by the router, which matched no route. A language that is
     * off or not added is the default language here (the page is a 404 either way).
     */
    private static function setContentLanguage(Request $request): void
    {
        if ($request->attributes->get(SetContentLocale::APPLIED) === true) {
            return;
        }

        $route = $request->route();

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
