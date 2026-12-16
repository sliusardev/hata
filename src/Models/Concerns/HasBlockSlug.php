<?php

namespace Hata\Models\Concerns;

use Hata\Content\BlockType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Block types only, for good: a block is never a public page, yet it still needs an internal name. A block type's
 * record has no public address (no public resource, so `HasPublicAddress` leaves it alone), but its `slug` and
 * `path` are still stored: internal names, unique per type
 * and language (`(type, locale, path)`), made on every Eloquent save that needs one: a new record, a new slug or a
 * new language. The slug made from the typed one, else the title, else the type's key, with `-2`, `-3`… while taken
 * (trashed records count); the path is the slug (a block type is flat). One query then; none for any other save.
 * An entry of a type no registered content type has keeps the path it is given; saved without one it is an
 * `InvalidArgumentException` naming the type (before the database's NOT NULL would refuse it). In memory.
 *
 * @phpstan-require-extends Entry
 */
trait HasBlockSlug
{
    public static function bootHasBlockSlug(): void
    {
        static::saving(function (Entry $entry): void {
            $type = app(ContentTypes::class)->find((string) $entry->type);

            // a type no longer (or never) registered: a stored row keeps its path, a row without one is refused
            if ($type === null && (string) $entry->path === '') {
                throw new InvalidArgumentException("An entry of the type [{$entry->type}] cannot get a path: no content type of that key is registered.");
            }

            if (! $type instanceof BlockType
                || ($entry->exists && (string) $entry->path !== '' && ! $entry->isDirty(['slug', 'locale']))) {
                return;
            }

            $locale = (string) $entry->locale !== '' ? (string) $entry->locale : app(ContentLocales::class)->defaultCode();
            $slug = Slugs::from((string) $entry->slug, $locale);
            $slug = $slug !== '' ? $slug : Slugs::from((string) $entry->title, $locale);
            $slug = $slug !== '' ? $slug : (string) $entry->type;

            $taken = Slugs::candidates(
                Entry::withTrashed()
                    ->where('type', $entry->type)
                    ->where('locale', $locale)
                    ->when($entry->exists, fn (Builder $query) => $query->whereKeyNot($entry->getKey())),
                $slug,
            )->pluck('path')->flip();

            $slug = Slugs::firstFree($slug, fn (string $candidate): bool => isset($taken[$candidate]));
            $entry->slug = $slug;
            $entry->path = $slug;
        });
    }
}
