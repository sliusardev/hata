<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Security\Blocklist;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a blocked visitor with a bare 403. Global and last there: after Laravel's `TrustProxies`, which tells the
 * visitor's address from the proxy's, and before a session, a route or a view.
 */
final class RefuseBlockedAddresses
{
    public function __construct(private readonly Blocklist $blocklist) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->blocklist->has($request->ip())
            ? new Response('Forbidden', 403, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'])
            : $next($request);
    }
}
