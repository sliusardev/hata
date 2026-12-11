<?php

namespace Hata\Support\PublicSite;

use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Content\ContentSource;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Localization\ReservedSlugs;
use LogicException;

/**
 * The sources of public addresses (`Hata::publicSources()`), in order: Hata registers `content` (ContentSource), a
 * module adds its own. Bound as a singleton.
 *
 * Two sources never claim one base in any language: adding a source checks its bases against the others' and the
 * reserved names (assertBaseFree()); content's types are checked as they register (ContentTypes::register()), so
 * adding content checks nothing and costs nothing.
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
     * Refuses a source whose base, in any language of the catalogue, another source claims or is reserved.
     *
     * @param  PublicSource  $entry
     *
     * @throws LogicException
     */
    public function add(Entry $entry): static
    {
        if (! $entry instanceof ContentSource) {
            foreach ($this->basesOf($entry) as $base) {
                $this->assertBaseFree($base, $entry->key);
            }
        }

        return parent::add($entry);
    }

    /**
     * The source that answers an address whose first segment is `$firstSegment`, and the base it claimed: the source
     * whose base in the language is that segment, else the one claiming the root (`''`, the whole path is its own).
     * In memory, no query.
     *
     * @return array{0: PublicSource, 1: string}|null
     */
    public function claim(string $locale, string $firstSegment): ?array
    {
        $root = null;

        foreach ($this->all() as $source) {
            foreach ($source->bases($locale) as $base) {
                if ($base === $firstSegment) {
                    return [$source, $base];
                }

                if ($base === '' && $root === null) {
                    $root = $source;
                }
            }
        }

        return $root === null ? null : [$root, ''];
    }

    /**
     * Refuses a base that is reserved (ReservedSlugs) or that a source other than `$owner` claims in any language.
     *
     * @throws LogicException naming both owners
     */
    public function assertBaseFree(string $base, string $owner): void
    {
        if ($base !== '' && app(ReservedSlugs::class)->contains($base)) {
            throw new LogicException("The public base [{$base}] of [{$owner}] is a reserved name.");
        }

        $holder = $this->claimant($base, except: $owner);

        if ($holder !== null) {
            throw new LogicException("The public base [{$base}] of [{$owner}] is already claimed by [{$holder}].");
        }
    }

    /**
     * Who claims the base in any language of the catalogue, leaving out the source (or the owner) `$except`; null
     * when nobody does. A source's bases cost one call per catalogue language (about 130).
     */
    public function claimant(string $base, string $except): ?string
    {
        $locales = app(LanguageCatalog::class)->codes();

        foreach ($this->all() as $source) {
            if ($source->key === $except) {
                continue;
            }

            foreach ($locales as $locale) {
                if (in_array($base, $source->bases($locale), true)) {
                    $holder = $source->baseOwner($base, $locale);

                    if ($holder !== $except) {
                        return $holder;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Every base a source claims in some language of the catalogue.
     *
     * @return list<string>
     */
    private function basesOf(PublicSource $source): array
    {
        $bases = [];

        foreach (app(LanguageCatalog::class)->codes() as $locale) {
            foreach ($source->bases($locale) as $base) {
                $bases[$base] = true;
            }
        }

        return array_map(strval(...), array_keys($bases));
    }
}
