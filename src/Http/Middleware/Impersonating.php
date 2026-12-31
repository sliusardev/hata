<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Security\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * While somebody is signed in as another user: "Sign out" returns them to their own account, Fortify's forms of the
 * account's security refuse, and every page says so. Any other request costs one read of the session.
 */
class Impersonating
{
    /**
     * Route names of Fortify's and the passkeys' that would give or take away a way into the account.
     */
    private const array REFUSED = ['user-password.update', 'user-profile-information.update', 'two-factor.*', 'passkey.*', 'password.confirm', 'password.confirm.store'];

    public function __construct(private readonly Impersonation $impersonation) {}

    /**
     * @param  Closure(Request): SymfonyResponse  $next
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        if (! $this->impersonation->active()) {
            return $next($request);
        }

        if ($request->routeIs('logout')) {
            $this->impersonation->leave();

            return redirect()->route('dashboard');
        }

        if ($request->routeIs(self::REFUSED)) {
            $this->impersonation->refuse();
        }

        $response = $next($request);

        // asked again: the request itself may have ended it
        if ($response instanceof Response && $this->impersonation->active()) {
            $this->addBar($request, $response);
        }

        return $response;
    }

    private function addBar(Request $request, Response $response): void
    {
        $content = $response->getContent();

        if ($content === false || ($end = strripos($content, '</body>')) === false) {
            return;
        }

        $original = $response->original;
        $bar = view('hata::partials.impersonation-bar', ['user' => $request->user()])->render();

        $response->setContent(substr_replace($content, $bar, $end, 0));
        $response->original = $original;
    }
}
