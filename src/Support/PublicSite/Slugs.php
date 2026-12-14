<?php

namespace Hata\Support\PublicSite;

use Closure;
use Hata\Contracts\Transliterator;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The slug rules of public records (`ResourcePaths`, content's types among them) and of block records' internal
 * names (`HasBlockSlug`): a slug from a text, the paths a free slug must avoid, and the first free one with `-2`, `-3`…
 * added.
 */
final class Slugs
{
    /**
     * The slug a title gives in a content language (the site's default when null); empty when the title has nothing
     * to make one from. The language's transliterator (`hata.content.transliterators`: its code, else the part
     * before `-`/`_`, else `*`; Ukrainian by KMU 2010 out of the box, other languages none) turns it into Latin letters first, then
     * `Str::slug()` with the language's ASCII rules handles the rest. No query.
     */
    public static function from(string $text, ?string $locale = null): string
    {
        $locale = strtolower($locale ?? app(ContentLocales::class)->defaultCode());
        $base = strtok($locale, '-_') ?: $locale;
        $transliterator = self::transliterator(self::configured($locale) ?? self::configured($base) ?? '*');

        return Str::slug($transliterator !== null ? $transliterator->transliterate($text) : $text, language: $base);
    }

    /**
     * The code itself when `hata.content.transliterators` lists it (with a class or null), else null.
     */
    private static function configured(string $code): ?string
    {
        $map = config('hata.content.transliterators');

        return is_array($map) && array_key_exists($code, $map) ? $code : null;
    }

    private static function transliterator(string $code): ?Transliterator
    {
        $class = config('hata.content.transliterators')[$code] ?? null;

        if (! is_string($class) || $class === '') {
            return null;
        }

        $transliterator = app($class);

        if (! $transliterator instanceof Transliterator) {
            throw new InvalidArgumentException("The transliterator of [{$code}] in hata.content.transliterators must implement ".Transliterator::class.'.');
        }

        return $transliterator;
    }

    /**
     * Narrows the query to the rows whose `path` a slug at `$prefix` could clash with: the path itself and every
     * path that starts with it and a hyphen (its suffixed forms).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function candidates(Builder $query, string $prefix): Builder
    {
        return $query->where(fn (Builder $query) => $query->where('path', $prefix)->orWhere('path', 'like', $prefix.'-%'));
    }

    /**
     * The slug, or the first of `slug-2`, `slug-3`… that `$isTaken` lets through. In memory: the caller reads what is
     * taken once (`candidates()`) before.
     *
     * @param  Closure(string): bool  $isTaken
     */
    public static function firstFree(string $slug, Closure $isTaken): string
    {
        $candidate = $slug;

        for ($number = 2; $isTaken($candidate); $number++) {
            $candidate = $slug.'-'.$number;
        }

        return $candidate;
    }
}
