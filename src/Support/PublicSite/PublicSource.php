<?php

namespace Hata\Support\PublicSite;

use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One source of public addresses (`Hata::publicSources()`): Hata's (`ResourceSource`: every resource's records,
 * content's types among them), a module's own records. The source claims the first segments of its addresses (its bases) in
 * memory, then answers the lookup (before the session, no viewer), the resolution for the viewer, the response, its
 * sitemap lines and the time it last changed. ContentRouter asks the sources and never names a model.
 *
 * A source is kept for the whole process (a registry entry): it never holds a request-scoped service, it resolves one
 * when it needs it.
 */
abstract class PublicSource implements Entry
{
    /**
     * Who may see a source: everyone; whether a record is shown is the source's resolve().
     */
    public string|Closure|null $permission {
        get => null;
    }

    public function __construct(
        public readonly string $key,
        public readonly int $order = 0,
    ) {}

    /**
     * The first segments this source claims in the language, matched in memory. `''` claims the root (the whole
     * path is the source's): the resources at the root (content's pages among them), a module's records. Several sources may claim
     * the root; they share one address space there (`holds()`), and the router asks them in order until one answers.
     *
     * @return list<string>
     */
    abstract public function bases(string $locale): array;

    /**
     * What the address holds, whoever asks: `$base` is the claimed segment, `$rest` the path below it (`''` for the
     * bare base; the whole path when `$base` is the root). Runs before the session, with no viewer.
     */
    abstract public function lookup(string $locale, string $base, string $rest): ?PublicLookup;

    /**
     * What the viewer gets at the address the lookup found: the record (a preview when it is not public and the
     * viewer may edit it), the list, a redirect (only to a record the viewer may see), or null for a 404.
     */
    abstract public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): ?PublicMatch;

    /**
     * The page of a record or a list that resolve() matched (a view, a redirect, or whatever a replaced page returns).
     */
    abstract public function respond(PublicMatch $match, Request $request): Response;

    /**
     * The `<url>` chunks of the source's public addresses in the active languages (Sitemap::url() builds one).
     *
     * @param  list<string>  $activeLocales
     * @return Generator<int, string>
     */
    abstract public function sitemap(array $activeLocales): Generator;

    /**
     * Whether a record of the source holds the path at the root in the language (trashed ones included, where the
     * source has a trash): the other root owners ask it before they take a path there, so a path at the root is held
     * once (`PublicSources::rootHolder()`; the resources' engine asks a module's source when a root record's slug is
     * checked, a page's included, and a module asks the `resources` source). Only a root record's first segment is
     * asked, never a path below a parent: a module answers true for every first segment it serves (`shop` for
     * `/shop/<item>`). Asked of a source that claims the root (`''` in bases()). By default whether its lookup answers
     * the path; a source whose lookup leaves out trashed records overrides it.
     */
    public function holds(string $locale, string $path): bool
    {
        return $this->lookup($locale, '', $path) !== null;
    }

    /**
     * When the source's addresses last changed, for the sitemap's `Last-Modified`; null when the sitemap's own query
     * covers it or the source has nothing.
     */
    public function lastModified(): ?CarbonImmutable
    {
        return null;
    }

    /**
     * What the source's sitemap lines are made of besides `lastModified()`, as a text that changes when it does (the
     * number of records and the newest key, for a delete that leaves no date behind), so the finished sitemap may be
     * kept and sent again. Null when the source cannot tell, as by default: the sitemap is then built on each request.
     *
     * @param  list<string>  $activeLocales
     */
    public function sitemapVersion(array $activeLocales): ?string
    {
        return null;
    }

    /**
     * Who holds a base in the language, for the messages of a clash: the source's key; a source with several owners
     * (content: one per type) names the one.
     */
    public function baseOwner(string $base, string $locale): string
    {
        return $this->key;
    }

    /**
     * Whether the source's owners check their bases themselves as they register (content's types, resources), so
     * adding the source checks nothing (PublicSources::add()). A module's source answers no: its bases are checked
     * when it is added.
     */
    public function checksOwnBases(): bool
    {
        return false;
    }

    /**
     * Whether the user may preview some record of the source: the pages of a content language that is switched off
     * open for such a user only (SetContentLocale), and resolve() then checks the record's own. None by default.
     */
    public function maySomePreview(HataUser $user): bool
    {
        return false;
    }

    /**
     * The gate every source's resolve() shares for a record: a record that is not public, or any record when
     * `$previewOnly` (its language is switched off), is shown only to a viewer who may preview it, as a preview; an
     * old path leads to the record's address only when the viewer may see the record. Null is a 404, the same for a
     * hidden record as for a miss. `$mayPreview` is asked only when it decides.
     *
     * @param  Closure(): bool  $mayPreview
     */
    protected function admit(PublicLookup $lookup, Closure $mayPreview, bool $previewOnly = false): ?PublicMatch
    {
        $record = $lookup->record;

        if ($record === null) {
            return null;
        }

        $preview = $previewOnly || ! $record->isPublic();

        if ($preview && ! $mayPreview()) {
            return null;
        }

        return $lookup->redirect ? PublicMatch::redirect($record->publicUrl()) : PublicMatch::record($this, $record, $preview);
    }

    /**
     * A record's addresses in the active languages, in the site's order, for `hreflang` and the switcher:
     * `$urlIn(code)` gives the address in the language, or null where the record has none. No query.
     *
     * @param  Closure(string): ?string  $urlIn
     * @return array<string, string> code => address
     */
    protected function alternatesIn(Closure $urlIn): array
    {
        $alternates = [];

        foreach (app(ContentLocales::class)->active() as $language) {
            $url = $urlIn($language->code);

            if ($url !== null) {
                $alternates[$language->code] = $url;
            }
        }

        return $alternates;
    }
}
