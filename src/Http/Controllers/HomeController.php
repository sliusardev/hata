<?php

namespace Hata\Http\Controllers;

use Hata\Blocks\BlockContext;
use Hata\Contracts\HataUser;
use Hata\Support\Content\HomePage;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourcePage;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\SiteName;
use Hata\Support\Seo\SiteSchema;
use Hata\Themes\ThemeViews;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The site's address in every language, unless the site has its own route for `/`: what the home's chain answers
 * (`HomePage::resolve()`). The language's home record when it is public (drawn by `ResourcePage` as the home); else
 * the theme's unpublished home (`home/unpublished/…`, while a home record exists elsewhere or is not public here) or its
 * own home (indexed, `$record` null), Hata's plain home (the site name and description, indexed) where a
 * home record exists in some language but none is public here, or the Hata introduction (not indexed) while there is
 * no home record at all or the home type is off. The alternates stay each active language's home address.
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
        $viewer = $user instanceof HataUser ? $user : null;
        $locale = $this->locales->current()->code;
        $answer = $home->resolve($locale);

        if ($answer->record !== null) {
            SiteSchema::home($meta);

            return $page->show($answer->record, preview: false, languageOff: false, viewer: $viewer, home: true);
        }

        $url = $this->locales->route('home');
        $view = (string) $answer->view;
        $builtIn = $home->builtInView($locale);

        $meta
            ->setTitle(SiteName::current())
            ->setOgTitle(SiteName::current())
            ->setCanonical($url);

        // the strip for a user who may edit the home: fill it in (no record anywhere yet), or publish this language's
        $type = $home->type();
        $hint = null;
        $hintUrl = null;

        if ($type !== null && $viewer !== null && $type->allows('edit', $viewer) && $viewer->can('admin.access')) {
            $hint = $home->exists($locale) ? 'unpublished' : 'fill';
            $hintUrl = $type->getUrl('index', ['locale' => $locale]);
        }

        // resolved here, not held: the language's home record, when it exists here but is not public, still names
        // the home's group
        app(BlockContext::class)->forHome($answer->entry);

        // The introduction is Hata's, not the site's: kept out of search results (and out of the sitemap). A theme's
        // own home is the site's, indexed whether or not a home record exists.
        $meta->setNoindex($view === 'hata::site.home');

        if (! $meta->isNoindex()) {
            SiteSchema::home($meta);
        }

        // `entry` and `record` are null for a theme's home: no home record is public here
        return $views->response($view, $builtIn, ['hint' => $hint, 'hintUrl' => $hintUrl, 'entry' => null, 'record' => null]);
    }
}
