<?php

namespace Hata\Redirects;

use Hata\Support\Content\ContentRouter;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Whether something opens at an address already, so a redirect from it would never run. For a warning: a route of the
 * site with parameters may answer or not, and is not counted.
 */
final class LivingPages
{
    public function __construct(
        private readonly AnswerMisses $misses,
        private readonly ContentLocales $locales,
        private readonly ContentRouter $router,
    ) {}

    public function hides(OldAddress $address): bool
    {
        $request = Request::create(url($address->path));

        if (! $this->misses->mayAnswer($request)) {
            return true;
        }

        try {
            // a copy: matching binds the route to the request
            $route = clone Route::getRoutes()->match($request);
        } catch (HttpExceptionInterface) {
            return false;
        }

        $path = $route->parameter('path');

        if (is_string($path) && in_array($route->getName(), ['content', ContentLocales::ROUTE_PREFIX.'content'], true)) {
            $code = $this->locales->codeForPrefix($route->parameter('locale'));

            return $this->locales->isActive($code) && $this->router->lookup($code, $path)?->isPublic() === true;
        }

        return array_diff(array_keys($route->parameters()), ['locale']) === [];
    }
}
