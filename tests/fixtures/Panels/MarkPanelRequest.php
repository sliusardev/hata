<?php

namespace Tests\Fixtures\Panels;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A panel's route middleware that marks the response, so a test sees which routes run it.
 */
class MarkPanelRequest
{
    public function handle(Request $request, Closure $next, string $mark = 'auth'): Response
    {
        $response = $next($request);
        $response->headers->set('X-Panel-Middleware', $mark);

        return $response;
    }
}
