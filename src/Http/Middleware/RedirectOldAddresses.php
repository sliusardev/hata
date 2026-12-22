<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Redirects\AnswerMisses;
use Hata\Redirects\OldAddress;
use Hata\Redirects\Redirects;
use Hata\Support\Content\ContentRouter;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two kinds of old addresses that would never reach a 404 of their own (`AnswerMisses`). Before the session and before
 * RedirectToLanguagePrefix; any other request passes with no query.
 *
 * - `/index.php?id=5`: PHP takes it for this site's own front controller, so the home page would open.
 * - A content address whose language should have another prefix (`/old` on a site with `/uk/…`): it would be sent to
 *   `/uk/old`, where no redirect is written. Only when no page opens there.
 */
class RedirectOldAddresses
{
    public function __construct(
        private readonly Redirects $redirects,
        private readonly ContentLocales $locales,
        private readonly ContentRouter $router,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true) || ! ($this->isOldScript($request) || $this->hasOtherPrefix($request))) {
            return $next($request);
        }

        return rescue(fn (): ?Response => $this->redirect($request)) ?? $next($request);
    }

    private function redirect(Request $request): ?Response
    {
        $address = OldAddress::fromRequest($request);
        $redirect = $address === null ? null : $this->redirects->find($address);

        return $address === null || $redirect === null || (! $this->isOldScript($request) && $this->opens($request))
            ? null
            : AnswerMisses::response($redirect, $address);
    }

    private function isOldScript(Request $request): bool
    {
        return $request->getPathInfo() === '/' && str_ends_with($request->getBaseUrl(), '.php');
    }

    private function hasOtherPrefix(Request $request): bool
    {
        $route = $request->route();

        if (! $route instanceof Route || ! is_string($route->parameter('path')) || ! in_array($route->getName(), ['content', ContentLocales::ROUTE_PREFIX.'content'], true)) {
            return false;
        }

        $prefix = $route->parameter('locale');

        return $this->locales->canonicalPrefix($prefix) !== $prefix;
    }

    private function opens(Request $request): bool
    {
        $code = $this->locales->codeForPrefix($request->route('locale'));

        return $this->locales->isActive($code) && $this->router->lookup($code, (string) $request->route('path'))?->isPublic() === true;
    }
}
