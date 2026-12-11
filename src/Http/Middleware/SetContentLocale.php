<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\PublicSite\PublicSources;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides the content language of a public page from its address (routes registered with Route::localized()).
 *
 * The `{locale}` segment is a language's prefix, code or one of its variants (ContentLocales::codeForPrefix()), no
 * segment the default language; that language applies when it is on, and it is a 404 when it is off (but a preview
 * of a content record for an editor) or not added. A GET or HEAD address with the wrong prefix never gets here:
 * RedirectToLanguagePrefix, before the session, sends it to the right one; any other method is served in the
 * language its address names. Whatever the prefix, the language's code is what is set. Livewire runs this
 * middleware again on its update requests (it is a persistent middleware), against the page's original address,
 * so a component keeps the language of the page it lives on.
 */
class SetContentLocale
{
    /**
     * The request attribute set once this middleware has decided the content language (read by ThemeErrorPages, so
     * an error page answered after it keeps the language it chose).
     */
    public const string APPLIED = 'hata.content_locale_applied';

    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $prefix = $route?->parameter('locale');
        $code = $this->locales->codeForPrefix($prefix);
        // Livewire re-runs this middleware on its update requests, against the page's own address. Told by the
        // real request's route, not by a header any visitor could send.
        $fromLivewire = app(HandleRequests::class)->isLivewireRoute();

        if (! $this->locales->isActive($code)) {
            abort_unless($this->mayPreviewOffLanguage($request, $code, $fromLivewire), 404);
        }

        $route?->forgetParameter('locale');

        $name = $route?->getName();

        $this->locales->setCurrent($code, $route === null || $name === null ? null : [
            'name' => Str::after($name, ContentLocales::ROUTE_PREFIX),
            // Only what the address carries: a route's defaults (Route::view's view name) are parameters too.
            'parameters' => Arr::only($route->parameters(), $route->parameterNames()),
        ]);

        app()->setLocale($code);

        // A string the content language has no translation for shows in the site's default interface language.
        app('translator')->setFallback($this->locales->interfaceDefault());
        $request->attributes->set(self::APPLIED, true);

        if (! $fromLivewire && $request->hasSession() && $request->session()->get(ContentLocales::SESSION_KEY) !== $code) {
            $request->session()->put(ContentLocales::SESSION_KEY, $code);
        }

        return $next($request);
    }

    /**
     * A language that is switched off opens only as a preview: a public record's address, for a signed-in user who
     * may preview some record of a public source (PublicSource::maySomePreview(): edit a content type, a resource; the
     * source then checks the record's own). Everything else in that language, and a language that is not added, stays
     * 404.
     */
    private function mayPreviewOffLanguage(Request $request, string $code, bool $fromLivewire): bool
    {
        $user = $request->user();

        if ($fromLivewire || ! $user instanceof HataUser || ! $this->locales->has($code)) {
            return false;
        }

        if (Str::after((string) $request->route()?->getName(), ContentLocales::ROUTE_PREFIX) !== 'content') {
            return false;
        }

        return array_any(app(PublicSources::class)->all(), fn (PublicSource $source): bool => $source->maySomePreview($user));
    }
}
