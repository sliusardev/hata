<?php

namespace Hata\Support\Content;

use Hata\Contracts\HataUser;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicSources;

/**
 * Finds what a public address shows, in the request's language, by asking the public sources (`Hata::publicSources()`:
 * the resources' source, content's entries among them, and a module's records); it names no model itself.
 *
 * The bases come from code, so the route is a single cacheable wildcard. The first segment is matched against the
 * sources' bases in memory (PublicSources::claim()): the source whose base it is answers the rest of the path, else
 * the sources at the root (the resources' source, whose root owners content's pages are among, then a module's) are
 * asked the full path in turn until one answers, and an address no source claims costs no query.
 * The lookup needs no viewer and runs before the session (LookUpContent); what the viewer may see is then the
 * source's resolve().
 */
class ContentRouter
{
    /**
     * What a content address can look like: lowercase slugs joined by `/`. The route carries it, so any other
     * address (`/favicon.ico`, `/.env`, `/About`) is the router's own 404, before any middleware or query.
     */
    public const string PATH_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*';

    public function __construct(
        private readonly PublicSources $sources,
    ) {}

    /**
     * The request attribute in which LookUpContent hands its PublicLookup to the controller, so a hit is not
     * looked up twice.
     */
    public const string LOOKUP_ATTRIBUTE = 'content.lookup';

    /**
     * What the address holds, whoever asks: the claiming source's lookup (PublicSource::lookup()) with the claimed
     * base and the path below it, or the first answer of the sources at the root, asked in order. No query for an
     * address no source claims.
     */
    public function lookup(string $locale, string $path): ?PublicLookup
    {
        // The route already holds to this; checked again for direct calls, and because MySQL compares paths
        // without regard to case. `\z`, not `$`, which would accept a trailing newline.
        if (preg_match('#^'.self::PATH_PATTERN.'\z#', $path) !== 1) {
            return null;
        }

        $segments = explode('/', $path, 2);

        foreach ($this->sources->claim($locale, $segments[0]) as [$source, $base]) {
            $lookup = $source->lookup($locale, $base, $base === '' ? $path : ($segments[1] ?? ''));

            if ($lookup !== null) {
                return $lookup;
            }
        }

        return null;
    }

    /**
     * What the viewer gets at the address: the lookup's source decides (PublicSource::resolve()). Takes the lookup
     * LookUpContent already made, else makes it.
     */
    public function resolve(string $locale, string $path, ?HataUser $viewer, ?PublicLookup $lookup = null): ?PublicMatch
    {
        $lookup ??= $this->lookup($locale, $path);

        return $lookup?->source->resolve($lookup, $locale, $viewer);
    }
}
