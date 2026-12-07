<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends an address of a public page (routes registered with Route::localized()) to the first segment its language
 * should have (ContentLocales::canonicalPrefix()): `/uk/…` to `/ua/…` when `ua` is that language's prefix, the
 * default language's prefix away while its prefix is off, and onto an address without one while it is on (`/` →
 * `/ua`). Only GET and HEAD: any other method is served where it was sent. A 301 with the path and the query kept,
 * answered before the session (ordered before StartSession and LookUpContent by HataServiceProvider), so it starts
 * no session, sets no cookie and runs no query.
 *
 * Not a Livewire persistent middleware: Livewire's update requests never run it (SetContentLocale reads their language).
 */
class RedirectToLanguagePrefix
{
    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        // Only a read is redirected: a form sent with another method would lose its body on the way, so it is served
        // at its own address, in the language that address names (SetContentLocale reads a code or no prefix too).
        if (! $route instanceof Route || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $prefix = $route->parameter('locale');
        $canonical = $this->locales->canonicalPrefix($prefix);

        if ($canonical === $prefix) {
            return $next($request);
        }

        // Empty segments dropped: `/ua///evil.com` without its prefix must not become `//evil.com`, another site.
        $segments = array_values(array_filter(explode('/', $request->path()), fn (string $segment): bool => $segment !== ''));

        if (is_string($prefix)) {
            array_shift($segments);
        }

        if ($canonical !== null) {
            array_unshift($segments, $canonical);
        }

        $query = $request->getQueryString();

        // Not cacheable for good: after the language settings change, this address may be a real one.
        // The leading slash: `url()` returns a first segment such as `mailto:x` or `file:/x` as it is, off the site.
        return redirect(url('/'.implode('/', $segments)).($query === null ? '' : '?'.$query), 301)
            ->header('Cache-Control', 'no-cache');
    }
}
