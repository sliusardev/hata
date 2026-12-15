<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Support\Content\ContentRouter;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Looks up what a content address holds before the session starts (it is ordered before StartSession by
 * HataServiceProvider::configureMiddleware()), so a slug-shaped address with no record and no redirect (`/wp-admin`,
 * `/xmlrpc`) answers 404 with no session and no cookie. A miss costs the claiming sources' queries (the resources'
 * source, `ResourceSource`: at the root one per table of the resources there and one for the old paths, so two on a
 * site whose root holds only content's pages; at a base one per resource sharing it and the old paths) and none
 * outside every base. Only on the `content` routes; their pages are plain
 * Blade, except a resource's page replaced through `getPublicPages()`, which may be a full-page Livewire component
 * (its own requests to `/livewire/...` never pass here).
 *
 * The language is read from the address as SetContentLocale reads it (ContentLocales::codeForPrefix()): a language
 * that is off or not added keeps its 404. An address with the wrong prefix never gets here: RedirectToLanguagePrefix,
 * ordered before this, redirects it.
 *
 * A record that is not public (or a redirect to one) must answer exactly like a miss, or the response would tell
 * that a draft exists. So the decision follows the request, not the record (mayBeSignedIn()): a request without a
 * session cookie cannot come from a signed-in editor, and its miss and its hidden record are the same 404 here,
 * before the session; a request with the session cookie goes on in both cases, with the lookup (null for a miss) in
 * the request's attributes, and the controller answers both after the session, where a preview can be allowed.
 */
class LookUpContent
{
    public function __construct(
        private readonly ContentLocales $locales,
        private readonly ContentRouter $router,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $code = $this->locales->codeForPrefix($route?->parameter('locale'));
        $path = $route?->parameter('path');

        // A language that is switched off answers 404, except that a request which may come from a signed-in user
        // goes on: SetContentLocale lets an editor preview its pages, after the session. One not added is always 404.
        if (! $this->locales->isActive($code)) {
            abort_unless($this->locales->has($code) && self::mayBeSignedIn($request), 404);
        }

        $lookup = is_string($path) ? $this->router->lookup($code, $path) : null;

        if (! self::mayBeSignedIn($request)) {
            // Only public content can be shown to this request: anything else is the same 404 as a miss.
            abort_if($lookup === null || ! $lookup->isPublic(), 404);
        }

        // Set for a miss too (null), so the controller answers it without looking the address up again.
        $request->attributes->set(ContentRouter::LOOKUP_ATTRIBUTE, $lookup);

        return $next($request);
    }

    /**
     * Whether the request could come from a signed-in user: it carries the session cookie
     * (`config('session.cookie')`) or a "remember me" cookie (`remember_<guard>_…`), with which a user whose session
     * has ended is signed in again once the session starts. Presence is enough; nothing is decrypted or read. Every
     * signed-in visitor has one of them, and probing bots send no cookies.
     */
    public static function mayBeSignedIn(Request $request): bool
    {
        if ($request->cookies->has((string) config('session.cookie'))) {
            return true;
        }

        foreach ($request->cookies->keys() as $name) {
            if (str_starts_with((string) $name, 'remember_')) {
                return true;
            }
        }

        return false;
    }
}
