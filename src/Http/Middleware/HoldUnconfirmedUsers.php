<?php

namespace Hata\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's own routes for two-factor authentication and passkeys ask only for a signed-in user. Somebody who signed up
 * with another person's address must not leave a passkey behind: it would still open the account after its owner took it
 * over with a new password.
 */
class HoldUnconfirmedUsers
{
    public function __construct(private readonly EnsureEmailIsVerified $verified) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('two-factor.*', 'passkey.*') && $request->user() !== null) {
            return $this->verified->handle($request, $next);
        }

        return $next($request);
    }
}
