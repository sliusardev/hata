<?php

namespace Hata\Http\Controllers;

use Hata\Blocks\BlockContext;
use Hata\Contracts\HataUser;
use Hata\Support\Content\HomePage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourcePage;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\SiteName;
use Hata\Themes\ThemeViews;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The site's address in every language, unless the site has its own route for `/`: what the home's chain answers
 * (`HomePage::resolve()`). The chosen record when it is public in the language (drawn by `ResourcePage` as the
 * home); else the theme's own home (indexed), Hata's plain home (the site name and description, indexed) where a
 * record is chosen but not public, or the Hata introduction (not indexed) while none is chosen. The alternates stay
 * each active language's home address.
 */
class HomeController extends Controller
{
    public function __construct(
        private readonly ContentLocales $locales,
    ) {}

    /**
     * The scoped services (HomePage, PageMeta, ThemeViews) arrive as arguments: a route keeps its controller for as
     * long as the router lives, which may be longer than one request.
     */
    public function __invoke(Request $request, HomePage $home, ResourcePage $page, PageMeta $meta, ThemeViews $views): Response
    {
        $user = $request->user();
        $answer = $home->resolve($this->locales->current()->code);

        if ($answer->record !== null) {
            return $page->show($answer->record, preview: false, languageOff: false, viewer: $user instanceof HataUser ? $user : null, home: true);
        }

        $url = $this->locales->route('home');
        $view = (string) $answer->view;
        $builtIn = $home->id() !== null ? 'hata::site.home-plain' : 'hata::site.home';

        $meta
            ->setTitle(SiteName::current())
            ->setOgTitle(SiteName::current())
            ->setCanonical($url);

        $hint = null;

        if ($user?->can('settings.edit')) {
            $hint = $home->id() !== null ? 'unpublished' : 'choose';
        }

        // resolved here, not held: the chosen page, when it exists here but is not public, still names the home's group
        app(BlockContext::class)->forHome($answer->chosen);

        // The introduction is Hata's, not the site's: kept out of search results (and out of the sitemap). A theme's
        // own home is the site's, indexed whether or not a page is chosen.
        $meta->setNoindex($view === 'hata::site.home');

        // `entry` is null for a theme's home: no page is chosen, or it is not public here
        return $views->response($view, $builtIn, ['hint' => $hint, 'entry' => null]);
    }
}
