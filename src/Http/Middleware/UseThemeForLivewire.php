<?php

namespace Hata\Http\Middleware;

use Closure;
use Hata\Themes\Themes;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A theme's own Livewire components (`themes/<key>/livewire`, named `theme::…`) answer their updates: Livewire's
 * update request is no public page, so nothing has put the request's theme in use when the component is looked up.
 * Runs in the `web` group, after the session started (a preview is read from it), and only for an update request with a
 * component named `theme::…`; every other request pays one route-name check.
 */
class UseThemeForLivewire
{
    public function handle(Request $request, Closure $next): Response
    {
        if (str_ends_with((string) $request->route()?->getName(), 'livewire.update') && $this->namesThemeComponent($request)) {
            app(Themes::class)->inUse();
        }

        return $next($request);
    }

    /**
     * Whether a component of the update is the theme's: its snapshot's name, never a text anywhere in the body (an
     * admin form whose field holds "theme::" must not load a theme's code).
     */
    private function namesThemeComponent(Request $request): bool
    {
        // the cheap test first: without the text there is no such component
        if (! str_contains($request->getContent(), 'theme::')) {
            return false;
        }

        $components = $request->input('components');

        foreach (is_array($components) ? $components : [] as $component) {
            $snapshot = is_array($component) && is_string($component['snapshot'] ?? null) ? json_decode($component['snapshot'], true) : null;
            $name = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;

            if (is_string($name) && str_starts_with($name, 'theme::')) {
                return true;
            }
        }

        return false;
    }
}
