<?php

namespace Hata\Models\Concerns;

use Hata\Content\BlockType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;

/**
 * Block types only; removed in roadmap item 7. A block type's record has no public address (no public resource, so
 * `HasPublicAddress` leaves it alone), but its `slug` and `path` are still stored: internal names, unique per type
 * and language (`(type, locale, path)`), made on every Eloquent save that needs one: a new record, a new slug or a
 * new language. The slug made from the typed one, else the title, else the type's key, with `-2`, `-3`… while taken
 * (trashed records count); the path is the slug (a block type is flat). One query then; none for any other save.
 *
 * @phpstan-require-extends Entry
 */
trait HasBlockSlug
{
    public static function bootHasBlockSlug(): void
    {
        static::saving(function (Entry $entry): void {
            if (! app(ContentTypes::class)->find((string) $entry->type) instanceof BlockType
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
