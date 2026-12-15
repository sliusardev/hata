<?php

namespace Hata\Support\Content;

use Closure;
use Hata\Content\Types\HomeType;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceRecord;
use Hata\Themes\ThemeViews;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;

/**
 * What the site's home draws in a language: the home page's record (`HomeType`, one per content language) or a view.
 * Bound `scoped`, so what it remembers lives for one request.
 *
 * The home resolves through a chain (resolve()), the first step that answers drawing it:
 *
 * 0. the site's own route for `/`, registered after Hata's (a site's `routes/web.php` loads after the packages'):
 *    it takes the address, and Hata's `HomeController` never runs (`ContentLocales::route('home')` still gives `/`;
 *    isHatasIn());
 * 1. the home record of the language, when the home type is on and the record is public there;
 * 2. while a home record exists in some language but none is public here: the theme's unpublished home
 *    (`home/unpublished/<HomeType::unpublishedTemplate()>`, then `home/unpublished/default`), else its own home view
 *    (`theme::home`, `$record` null), else Hata's plain home;
 * 3. with no home record anywhere (or the home type off): the theme's own home view, else Hata's introduction.
 *
 * steps() lists 1 to 3 in order, each a closure of the language that answers or passes, so a later step is added
 * there without changing the others or `HomeController`.
 */
class HomePage
{
    /**
     * @var array<string, array{record: ?Entry, exists: bool}> locale => the language's home record and whether any
     *                                                         language has one
     */
    private array $lookups = [];

    /**
     * @var Collection<int, Entry>|null
     */
    private ?Collection $all = null;

    /**
     * What the home draws in the language: the first step of the chain (steps()) that answers. The record step costs
     * lookup()'s one query (and its image's), only while the home type is on; the view step one view check (memoised
     * by `ThemeViews`).
     */
    public function resolve(string $locale): Home
    {
        foreach ($this->steps() as $step) {
            $home = $step($locale);

            if ($home !== null) {
                return $home;
            }
        }

        return $this->viewHome($locale);
    }

    /**
     * The chain's steps after the site's own route, in order.
     *
     * @return list<Closure(string): ?Home>
     */
    protected function steps(): array
    {
        return [$this->homeRecord(...), $this->viewHome(...)];
    }

    /**
     * Step 1: the home record of the language, when it is public there, drawn as a record of the home type.
     */
    private function homeRecord(string $locale): ?Home
    {
        $type = $this->type();
        $record = $this->recordFor($locale);

        return $type !== null && $record !== null && $record->isPublic()
            ? new Home(new ResourceRecord($type, $record, true), null, $record)
            : null;
    }

    /**
     * Steps 2 and 3: while a home record exists in some language (none is public here) the theme's unpublished home
     * (`home/unpublished/<key>` for `HomeType::unpublishedTemplate()`, then `home/unpublished/default`), its home
     * view, then Hata's plain home (`ThemeViews::unpublishedHome()`); with no home record anywhere the theme's home
     * view, else Hata's introduction (`ThemeViews::home()`). Always answers. The language's home record, public or
     * not, is still named (the blocks' home context).
     */
    private function viewHome(string $locale): Home
    {
        $views = app(ThemeViews::class);
        $type = $this->type();
        $view = $type !== null && $this->exists($locale)
            ? $views->unpublishedHome($type->unpublishedTemplate($locale), $this->builtInView($locale))
            : $views->home(null, $this->builtInView($locale));

        return new Home(null, $view, $this->recordFor($locale));
    }

    /**
     * Hata's own home view for the language when no record draws it: the plain home while a home record exists in
     * some language, else the introduction.
     */
    public function builtInView(string $locale): string
    {
        return $this->exists($locale) ? 'hata::site.home-plain' : 'hata::site.home';
    }

    /**
     * The home type when the site has it on, in memory.
     */
    public function type(): ?HomeType
    {
        return app(ContentTypes::class)->home();
    }

    /**
     * The home record of the language, in any state (the caller checks `isPublic()`); null without the home type.
     */
    public function recordFor(string $locale): ?Entry
    {
        return $this->lookup($locale)['record'];
    }

    /**
     * Whether a home record exists in any language (the plain home, not the introduction, stands in for one that is
     * not public).
     */
    public function exists(string $locale): bool
    {
        return $this->lookup($locale)['exists'];
    }

    /**
     * The home records of every language, without their bodies (`id`, `locale`, the state and `updated_at`), for the
     * sitemap: one query, none without the home type, remembered for the request.
     *
     * @return Collection<int, Entry>
     */
    public function all(): Collection
    {
        if ($this->all !== null) {
            return $this->all;
        }

        return $this->all = $this->type() === null
            ? new Collection
            : Entry::query()->ofType(HomeType::KEY)->get(['id', 'type', 'locale', 'status', 'published_at', 'updated_at', 'deleted_at']);
    }

    /**
     * The language's home record, else another language's, by ONE query (the language's first; its image loaded only
     * when it is the language's own), none without the home type: whether a record exists elsewhere tells the plain
     * home from the introduction at no extra cost.
     *
     * @return array{record: ?Entry, exists: bool}
     */
    private function lookup(string $locale): array
    {
        if (isset($this->lookups[$locale])) {
            return $this->lookups[$locale];
        }

        if ($this->type() === null) {
            return $this->lookups[$locale] = ['record' => null, 'exists' => false];
        }

        $found = Entry::query()
            ->ofType(HomeType::KEY)
            ->orderByRaw('case when locale = ? then 0 else 1 end', [$locale])
            ->orderBy('id')
            ->first();

        $own = $found !== null && $found->locale === $locale ? $found : null;
        // the picture only for a record that is drawn
        if ($own?->isPublic() === true) {
            $own->loadPublicImage();
        }

        return $this->lookups[$locale] = ['record' => $own, 'exists' => $found !== null];
    }

    /**
     * Whether Hata's home draws in the language (`HomeController`, steps 1 to 3): everywhere but in the language whose
     * home is `/` (no prefix) while the site's own route for `/` holds it (step 0: Laravel then drops Hata's `home`
     * name, as `ContentLocales::route()` reads it). In memory.
     */
    public function isHatasIn(string $locale): bool
    {
        return Route::has('home') || app(ContentLocales::class)->canonicalPrefix($locale) !== null;
    }
}
