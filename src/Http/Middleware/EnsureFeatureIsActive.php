<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Features\Features;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `hata.feature:quick-order` on a route: a 404 while the feature is off; with several (`hata.feature:cart,quick-order`)
 * all of them must be on. The route is always registered, so a switch works with cached routes too.
 */
class EnsureFeatureIsActive
{
    public function __construct(private readonly Features $features) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        foreach ($features as $feature) {
            abort_if($this->features->inactive($feature), 404);
        }

        return $next($request);
    }
}
