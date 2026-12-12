<?php

namespace Hata\Http\Controllers;

use Hata\Blocks\BlockContext;
use Hata\Support\Content\EntryPage;
use Hata\Support\Content\HomePage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\SiteName;
use Hata\Themes\ThemeViews;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The site's address in every language: the chosen page when it is public in the language; the plain home (the site
 * name and description, indexed) where a page is chosen but not public; the Hata introduction (not indexed) while no
 * page is chosen at all, unless the theme in use has its own home, which is indexed. The alternates stay each active language's home address.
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
    public function __invoke(Request $request, HomePage $home, EntryPage $entryPage, PageMeta $meta, ThemeViews $views): Response
    {
        $url = $this->locales->route('home');
        $chosen = $home->id() !== null;
        $record = $home->recordFor($this->locales->current()->code);

        if ($record !== null && $record->isPublic()) {
            return $entryPage->response($record, $request->user(), preview: false, languageOff: false, canonical: $url, home: true);
        }

        $meta
            ->setTitle(SiteName::current())
            ->setOgTitle(SiteName::current())
            ->setCanonical($url);

        $hint = null;

        if ($request->user()?->can('settings.edit')) {
            $hint = $chosen ? 'unpublished' : 'choose';
        }

        // resolved here, not held: the chosen page, when it exists here but is not public, still names the home's group
        app(BlockContext::class)->forHome($record);

        $builtIn = $chosen ? 'hata::site.home-plain' : 'hata::site.home';
        $view = $views->home(null, $builtIn);

        // The introduction is Hata's, not the site's: kept out of search results (and out of the sitemap). A theme's
        // own home is the site's, indexed whether or not a page is chosen.
        $meta->setNoindex($view === 'hata::site.home');

        // `entry` is null for a theme's home: no page is chosen, or it is not public here
        return $views->response($view, $builtIn, ['hint' => $hint, 'entry' => null]);
    }
}
