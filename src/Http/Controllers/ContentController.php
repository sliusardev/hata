<?php

namespace Hata\Http\Controllers;

use Hata\Support\Content\ContentRouter;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A record or a list at its public address (the `content` wildcard route, tried after every other route), from
 * whichever public source claims it (ContentRouter). Plain Blade, no Livewire. The source's respond() draws the page.
 */
class ContentController extends Controller
{
    public function __construct(
        private readonly ContentRouter $router,
        private readonly ContentLocales $locales,
    ) {}

    public function __invoke(Request $request, string $path): Response|RedirectResponse
    {
        $lookup = $request->attributes->get(ContentRouter::LOOKUP_ATTRIBUTE);

        // LookUpContent found nothing (a visitor with a session goes on to here, so their miss and their hidden record
        // are answered alike, after the session).
        abort_if($request->attributes->has(ContentRouter::LOOKUP_ATTRIBUTE) && $lookup === null, 404);

        $match = $this->router->resolve(
            $this->locales->current()->code,
            $path,
            $request->user(),
            $lookup instanceof PublicLookup ? $lookup : null,
        );

        abort_if($match === null, 404);

        if ($match->redirectTo !== null) {
            // Not kept for good: the old path may be taken by a new record later.
            return redirect($match->redirectTo, 301)->header('Cache-Control', 'no-cache');
        }

        // In a language that is switched off only a record opens, as a preview (the source decides who sees it); its
        // lists stay 404.
        abort_if($match->list !== null && ! $this->locales->isActive($this->locales->current()->code), 404);

        abort_if($match->source === null, 404);

        return $match->source->respond($match, $request);
    }
}
