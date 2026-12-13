<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the request in a panel (`ServePanel:<panel id>`, on every route of the panel, after `auth`): sets
 * `CurrentPanel`, then answers 403 unless the user may enter the panel (the gate `hata.panel`, its provider's
 * `canAccess()`; a super admin passes through `Gate::before`). Code only: the panels are built once per application instance.
 */
class ServePanel
{
    public function handle(Request $request, Closure $next, string $panel): Response
    {
        $current = app(Panels::class)->get($panel);
        app(CurrentPanel::class)->set($current);

        abort_unless(Gate::allows('hata.panel', $current), 403);

        return $next($request);
    }
}
