<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Themes\Themes;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A theme's own Livewire components (`themes/<key>/livewire`, named `theme::…`) answer their updates: Livewire's
 * update request is no public page, so nothing has put the request's theme in use when the component is looked up.
 * Runs in the `web` group, after the session started (a preview is read from it), and only for an update request whose
 * body names a `theme::` component; every other request pays one route-name check.
 */
class UseThemeForLivewire
{
    public function handle(Request $request, Closure $next): Response
    {
        if (str_ends_with((string) $request->route()?->getName(), 'livewire.update') && str_contains($request->getContent(), 'theme::')) {
            app(Themes::class)->inUse();
        }

        return $next($request);
    }
}
