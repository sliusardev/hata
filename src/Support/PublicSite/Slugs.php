<?php

namespace Hata\Support\PublicSite;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The slug rules content records (`EntryPaths`) and the records of resources with public pages (`ResourcePaths`)
 * share: a slug from a text, the paths a free slug must avoid, and the first free one with `-2`, `-3`… added.
 */
final class Slugs
{
    /**
     * The slug a title gives (transliterated); empty when the title has nothing to make one from.
     */
    public static function from(string $text): string
    {
        return Str::slug($text);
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
