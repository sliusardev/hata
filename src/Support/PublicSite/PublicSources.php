<?php

namespace Hata\Support\PublicSite;

use Closure;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Localization\ReservedSlugs;
use LogicException;

/**
 * The sources of public addresses (`Hata::publicSources()`), in order: Hata registers `resources` (ResourceSource), a
 * module adds its own. Bound as a singleton.
 *
 * The root (`''`) is shared: every source that claims it answers there in turn (claim()), in one address space that
 * each keeps by asking the others before it takes a path (rootHolder(), PublicSource::holds()).
 *
 * Two sources never claim one base in any language: adding a source checks its bases against the others' and the
 * reserved names (assertBaseFree()); content's types and the resources are checked as they register
 * (ContentTypes::register(), Resources::register()), so adding their sources checks nothing and costs nothing.
 *
 * The bases come from code, so a clash is a developer's mistake, found by the first run in development, in the test
 * suite or by any Artisan command (a deployment runs some): the checks run there only (checksBases()). A web request
 * of a production site pays nothing for them.
 *
 * @extends Registry<PublicSource>
 */
final class PublicSources extends Registry
{
    public function name(): string
    {
        return 'public source';
    }

    public function describe(Entry $entry): string
    {
        $locale = app(ContentLocales::class)->defaultCode();

        return "bases in [{$locale}]: [".implode(', ', array_map(fn (string $base): string => $base === '' ? '/' : $base, $entry->bases($locale))).']';
    }

    /**
     * Refuses a source whose base, in any language of the catalogue, another source claims or is reserved, unless its
     * owners check their own (PublicSource::checksOwnBases()). The reserved names and the other sources' bases are
     * read once per call, whatever the number of bases; nothing on a production web request (checksBases()).
     *
     * @param  PublicSource  $entry
     *
     * @throws LogicException
     */
    public function add(Entry $entry): static
    {
        if (! $entry->checksOwnBases()) {
            $this->assertBasesFree(self::basesAcross($entry->bases(...)), $entry->key);
        }

        return parent::add($entry);
    }

    /**
     * Does not re-check the bases: a change that moves a source onto another's base is the changer's mistake.
     *
     * @param  Closure(PublicSource): PublicSource  $change
     */
    public function modify(string $key, Closure $change): static
    {
        return parent::modify($key, $change);
    }

    /**
     * Frees the source's bases for the addresses of the others (the root records of the resources' source, pages
     * among them); checks nothing.
     */
    public function remove(string $key): static
    {
        return parent::remove($key);
    }

    /**
     * The sources that may answer an address whose first segment is `$firstSegment`, each with the base it claimed:
     * the one source whose base in the language is that segment, alone; else every source claiming the root (`''`,
     * the whole path is its own), in order, to be asked in turn until one answers (ContentRouter). Empty when none
     * claims it. In memory, no query.
     *
     * @return list<array{0: PublicSource, 1: string}>
     */
    public function claim(string $locale, string $firstSegment): array
    {
        $roots = [];

        foreach ($this->all() as $source) {
            foreach ($source->bases($locale) as $base) {
                if ($base === $firstSegment && $base !== '') {
                    return [[$source, $base]];
                }

                if ($base === '') {
                    $roots[$source->key] = [$source, ''];
                }
            }
        }

        return array_values($roots);
    }

    /**
     * The sources that claim the root in the language (`''` in bases()), in order. In memory.
     *
     * @return list<PublicSource>
     */
    public function atRoot(string $locale): array
    {
        return array_values(array_filter($this->all(), fn (PublicSource $source): bool => in_array('', $source->bases($locale), true)));
    }

    /**
     * The first source at the root in the language, other than `$except`, that holds the path there
     * (PublicSource::holds()): what a root owner asks before it takes a path, so a path at the root is held once
     * across sources. The resources' engine asks it for the modules' root sources (its own root owners, content's
     * pages among them, are one space it checks itself); a module's writes ask it for everyone. Each source asked costs
     * its own `holds()`; none for a language where no other source is at the root.
     */
    public function rootHolder(string $locale, string $path, ?string $except = null): ?PublicSource
    {
        foreach ($this->atRoot($locale) as $source) {
            if ($source->key !== $except && $source->holds($locale, $path)) {
                return $source;
            }
        }

        return null;
    }

    /**
     * Whether the segment is a base some source claims in the language (the root, `''`, is none). In memory: a root
     * record's first segment may not be one.
     */
    public function isBase(string $locale, string $segment): bool
    {
        return $segment !== '' && array_any($this->all(), fn (PublicSource $source): bool => in_array($segment, $source->bases($locale), true));
    }

    /**
     * Refuses a base that is reserved (ReservedSlugs) or that a source other than `$owner` claims in any language.
     *
     * @throws LogicException naming both owners
     */
    public function assertBaseFree(string $base, string $owner): void
    {
        $this->assertBasesFree([$base], $owner);
    }

    /**
     * Refuses the first of the bases that is reserved or that a source other than `$owner` claims, reading the
     * reserved names and the claims once, whatever the number of bases.
     *
     * @param  list<string>  $bases
     *
     * @throws LogicException naming both owners
     */
    public function assertBasesFree(array $bases, string $owner): void
    {
        if ($bases === [] || ! self::checksBases()) {
            return;
        }

        $reserved = app(ReservedSlugs::class)->all();
        $claims = $this->claims(except: $owner);

        foreach ($bases as $base) {
            $this->refuseTaken($base, $owner, $reserved, $claims);
        }
    }

    /**
     * Whether the bases are checked as their owners register: everywhere but on a web request of a production site
     * (`APP_ENV=production`), where the code has already met the checks in development, in the suite and in the
     * deployment's Artisan commands. Keeps the boot of every production request free of the catalogue-wide reads of
     * reserved names and claims.
     */
    public static function checksBases(): bool
    {
        return app()->runningInConsole() || ! app()->isProduction();
    }

    /**
     * Every base the sources claim in some language of the catalogue, with its owner (PublicSource::baseOwner(), the
     * first claimant), leaving out the source or the owner `$except`, and the root (`''`): several sources share it, so
     * it is never a clash. Each source's bases() runs once per catalogue
     * language (about 130); call it once and look bases up in the result.
     *
     * @return array<string, string> base => owner
     */
    public function claims(string $except): array
    {
        $claims = [];
        $locales = app(LanguageCatalog::class)->codes();

        foreach ($this->all() as $source) {
            if ($source->key === $except) {
                continue;
            }

            foreach ($locales as $locale) {
                foreach ($source->bases($locale) as $base) {
                    if ($base === '' || isset($claims[$base])) {
                        continue;
                    }

                    $owner = $source->baseOwner($base, $locale);

                    if ($owner !== $except) {
                        $claims[$base] = $owner;
                    }
                }
            }
        }

        return $claims;
    }

    /**
     * The distinct bases a claimer gives over every language of the catalogue: a source's bases(), a content type's
     * base (ContentTypes).
     *
     * @param  Closure(string): list<string>  $basesIn  locale => bases
     * @return list<string>
     */
    public static function basesAcross(Closure $basesIn): array
    {
        $bases = [];

        foreach (app(LanguageCatalog::class)->codes() as $locale) {
            foreach ($basesIn($locale) as $base) {
                $bases[$base] = true;
            }
        }

        return array_map(strval(...), array_keys($bases));
    }

    /**
     * @param  list<string>  $reserved  ReservedSlugs::all()
     * @param  array<string, string>  $claims  claims()
     *
     * @throws LogicException
     */
    private function refuseTaken(string $base, string $owner, array $reserved, array $claims): void
    {
        if ($base !== '' && in_array(mb_strtolower($base), $reserved, true)) {
            throw new LogicException("The public base [{$base}] of [{$owner}] is a reserved name.");
        }

        if (isset($claims[$base])) {
            throw new LogicException("The public base [{$base}] of [{$owner}] is already claimed by [{$claims[$base]}].");
        }
    }
}
