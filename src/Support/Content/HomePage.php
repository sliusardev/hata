<?php

namespace Hata\Support\Content;

use Closure;
use Hata\Content\ContentType;
use Hata\Content\Types\PagesType;
use Hata\Models\Entry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceRecord;
use Hata\Themes\ThemeViews;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * What the site's home draws in a language, and the page chosen as the home (`hata.content.home_page`): the record
 * itself and its translations, whatever their state. Bound `scoped`, so what it remembers lives for one request.
 *
 * The home resolves through a chain (resolve()), the first step that answers drawing it:
 *
 * 0. the site's own route for `/`, registered after Hata's (a site's `routes/web.php` loads after the packages'):
 *    it takes the address, and Hata's `HomeController` never runs (`ContentLocales::route('home')` still gives `/`);
 *    the chosen page then answers at its own address in that language (isHatasIn());
 * 1. the chosen record (a pages-type record of the chosen group in the language), when it is public there;
 * 2. the theme's own home view (`theme::home`);
 * 3. Hata's plain home (a record is chosen but is not public in the language), else Hata's introduction.
 *
 * steps() lists 1 to 3 in order, each a closure of the language that answers or passes, so a later step (a home of
 * code, a record of any public resource) is added there without changing the others or `HomeController`.
 */
class HomePage
{
    /**
     * @var array<string, ?Entry>
     */
    private array $records = [];

    private bool $groupKnown = false;

    private ?int $group = null;

    /**
     * What the home draws in the language: the first step of the chain (steps()) that answers. The record step costs
     * recordFor()'s query (and its image's) only when a record is chosen and the pages type is registered; the view
     * step one view check (memoised by `ThemeViews`).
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
        return [$this->chosenRecord(...), $this->viewHome(...)];
    }

    /**
     * Step 1: the chosen record in the language, when it is public there, drawn as a record of its type.
     */
    private function chosenRecord(string $locale): ?Home
    {
        $type = $this->pagesType();
        $record = $type === null ? null : $this->recordFor($locale);

        return $type !== null && $record !== null && $record->isPublic()
            ? new Home(new ResourceRecord($type, $record, true), null, $record)
            : null;
    }

    /**
     * Steps 2 and 3: the theme's home view, else Hata's plain home while a record is chosen (it is not public here),
     * else Hata's introduction (`ThemeViews::home()`). Always answers. The chosen record in the language, public or
     * not, is still named (the blocks' home context matches its group).
     */
    private function viewHome(string $locale): Home
    {
        $chosen = $this->id() !== null;

        return new Home(
            null,
            app(ThemeViews::class)->home(null, $chosen ? 'hata::site.home-plain' : 'hata::site.home'),
            $chosen && $this->pagesType() !== null ? $this->recordFor($locale) : null,
        );
    }

    /**
     * The pages type when the site has it switched on: the type of the chosen record. In memory.
     */
    private function pagesType(): ?ContentType
    {
        $types = app(ContentTypes::class);

        return $types->isActive(PagesType::KEY) ? $types->get(PagesType::KEY) : null;
    }

    /**
     * The chosen record's id, or null when none is chosen.
     */
    public function id(): ?int
    {
        // Task 3: the `home_page` setting is gone (the home is `HomeType`); no page is chosen until the chain reads the
        // home record, and id()/includes()/groupId() go
        return null;
    }

    /**
     * The record of the pages type in the chosen record's group and the language, in any state (the caller checks
     * `isPublic()`). One query, by a subquery on the group, and one for its image when it has one and its type shows
     * images.
     */
    public function recordFor(string $locale): ?Entry
    {
        if (array_key_exists($locale, $this->records)) {
            return $this->records[$locale];
        }

        $id = $this->id();

        if ($id === null || $this->pagesType() === null) {
            return $this->records[$locale] = null;
        }

        $record = Entry::query()
            ->ofType(PagesType::KEY)
            ->where('locale', $locale)
            ->where('entry_group_id', fn ($query) => $query->select('entry_group_id')->from('entries')->where('id', $id))
            ->first();

        $record?->loadPublicImage();

        return $this->records[$locale] = $record;
    }

    /**
     * Whether Hata's home draws in the language (`HomeController`, steps 1 to 3): everywhere but in the language whose
     * home is `/` (no prefix) while the site's own route for `/` holds it (step 0: Laravel then drops Hata's `home`
     * name, as `ContentLocales::route()` reads it). There the chosen page is not drawn at the home, so it stays at its
     * own address. In memory.
     */
    public function isHatasIn(string $locale): bool
    {
        return Route::has('home') || app(ContentLocales::class)->canonicalPrefix($locale) !== null;
    }

    /**
     * Whether the record is a page of the chosen record's group (the chosen one itself or a translation). The loaded
     * `groupRecords` only proves a match: ResourceSource::resolve() filters it (public records, active languages), so a miss there
     * falls back to the group's id, by at most one query per request.
     */
    public function includes(Entry $entry): bool
    {
        $id = $this->id();

        if ($id === null || $entry->type !== PagesType::KEY) {
            return false;
        }

        if ($entry->id === $id) {
            return true;
        }

        if ($entry->relationLoaded('groupRecords') && $entry->groupRecords->contains('id', $id)) {
            return true;
        }

        $group = $this->groupId();

        return $group !== null && $entry->entry_group_id === $group;
    }

    /**
     * The chosen record's current group (trashed included), by one query, remembered for the request.
     */
    public function groupId(): ?int
    {
        $id = $this->id();

        if ($id === null) {
            return null;
        }

        if (! $this->groupKnown) {
            $group = DB::table('entries')->where('id', $id)->value('entry_group_id');
            $this->group = $group === null ? null : (int) $group;
            $this->groupKnown = true;
        }

        return $this->group;
    }
}
