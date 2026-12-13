<?php

namespace Hata\Support\Content;

use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Models\EntryRedirect;
use Hata\Resources\RecordAddress;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\PublicSite\SaveLock;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Slugs and paths of records: generating a free slug, building a path and moving a record (with its
 * descendants) to a new path while keeping the old ones as redirects. It is a content type's address writer
 * (`RecordAddress`) until content's addresses move onto the resource address engine (6b): the interface's methods
 * take the record's type from the record (`Entry::type()`).
 */
class EntryPaths implements RecordAddress
{
    public function __construct(
        private readonly ReservedSlugs $reserved,
        private readonly ContentTypes $types,
        private readonly Resources $resources,
    ) {}

    /**
     * The slug a title gives; empty when the title has nothing to make one from.
     */
    public function slugFrom(string $title): string
    {
        return Slugs::from($title);
    }

    /**
     * The slug of a title with `-2`, `-3` and so on added while its path is taken (by a record of the same type
     * and language, trashed or not, or by a reserved name at the top level). `$ignore` is the record being
     * edited, which does not take its own path.
     */
    public function suggest(ContentType $type, string $locale, ?Entry $parent, string $title, ?Entry $ignore = null): string
    {
        $base = $this->slugFrom($title);

        if ($base === '') {
            return '';
        }

        $taken = Slugs::candidates($this->scope($type, $locale, $ignore), $this->pathFor($type, $parent, $base))
            ->pluck('path')
            ->flip();

        return Slugs::firstFree($base, fn (string $slug): bool => $this->isReserved($type, $locale, $parent, $slug) || isset($taken[$this->pathFor($type, $parent, $slug)]));
    }

    /**
     * Whether a slug may not be used because it would sit at the top of the address (no parent, and a type with
     * no base) and means something else: a reserved name, or the base of any registered type or resource with public
     * pages in that language. A block type's slug is an internal name, never an address, so nothing is reserved for it.
     */
    public function isReserved(ContentType $type, string $locale, ?Entry $parent, string $slug): bool
    {
        if (! $type->routable() || $parent !== null || $type->base($locale) !== null) {
            return false;
        }

        if ($this->reserved->contains($slug)) {
            return true;
        }

        foreach ($this->types->all() as $registered) {
            if ($registered->base($locale) === $slug) {
                return true;
            }
        }

        return in_array($slug, $this->resources->publicBases($locale), true);
    }

    public function pathFor(ContentType $type, ?Entry $parent, string $slug): string
    {
        return $parent === null ? $slug : $parent->path.'/'.$slug;
    }

    /**
     * Records of the type and language, trashed ones included, except `$ignore`.
     *
     * @return Builder<Entry>
     */
    public function scope(ContentType $type, string $locale, ?Entry $ignore = null): Builder
    {
        return Entry::query()
            ->withTrashed()
            ->where('type', $type->key())
            ->where('locale', $locale)
            ->when($ignore?->exists, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()));
    }

    /**
     * Gives the record a new path and every descendant (same type and language, trashed ones included) the new
     * prefix (`PathPrefix::replace()`, one statement), stores the old paths as redirects, and removes the redirects
     * whose path a record now holds. Runs inside the caller's transaction, in a fixed number of queries whatever the
     * number of descendants (the redirects' delete and upsert one per `PathPrefix::CHUNK` paths).
     * `$keepOldPaths = false` stores no redirects: for a record restored from the trash, whose old paths answered
     * nothing while it was there.
     */
    public function move(Entry $entry, string $newPath, bool $keepOldPaths = true): void
    {
        $oldPath = $entry->path;

        if ($oldPath === $newPath) {
            return;
        }

        $scope = fn () => Entry::query()->withTrashed()->where('type', $entry->type)->where('locale', $entry->locale);

        $moved = $scope()
            ->where(fn (Builder $query) => $query->whereKey($entry->getKey())->orWhere('path', 'like', $oldPath.'/%'))
            ->pluck('path', 'id');

        $entry->path = $newPath;
        $entry->save();

        PathPrefix::replace($entry->getConnection(), $entry->getTable(), $oldPath, $newPath, ['type' => $entry->type, 'locale' => $entry->locale]);

        foreach ($moved->map(fn (string $path): string => $newPath.substr($path, strlen($oldPath)))->values()->chunk(PathPrefix::CHUNK) as $chunk) {
            EntryRedirect::query()
                ->where('type', $entry->type)
                ->where('locale', $entry->locale)
                ->whereIn('path', $chunk->values())
                ->delete();
        }

        if (! $keepOldPaths) {
            return;
        }

        $now = now();

        foreach ($moved->chunk(PathPrefix::CHUNK) as $chunk) {
            EntryRedirect::upsert(
                $chunk->map(fn (string $path, int $id): array => [
                    'type' => $entry->type,
                    'locale' => $entry->locale,
                    'path' => $path,
                    'entry_id' => $id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all(),
                ['type', 'locale', 'path'],
                ['entry_id', 'updated_at'],
            );
        }
    }

    /**
     * Makes a record without descendants one of another language, at a path there: its old address stays as a
     * redirect, and a redirect that held the new address goes. Only sets the record's language and path; the
     * caller saves it, inside its transaction.
     */
    public function relocate(Entry $entry, string $locale, string $path): void
    {
        $now = now();

        EntryRedirect::upsert(
            [[
                'type' => $entry->type,
                'locale' => $entry->locale,
                'path' => $entry->path,
                'entry_id' => $entry->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['type', 'locale', 'path'],
            ['entry_id', 'updated_at'],
        );

        EntryRedirect::query()->where('type', $entry->type)->where('locale', $locale)->where('path', $path)->delete();

        $entry->locale = $locale;
        $entry->path = $path;
    }

    /**
     * For the caller's transaction, before it writes a record: locks the record's row and its parent's (in id order,
     * so two saves never wait on each other's lock) and checks what validation saw is still true. The record must
     * still be live with the language and path the caller loaded; the parent must still be a live record of the
     * language at the path the record's new path was built from, and not the record or anything under it. Two
     * requests can otherwise put a page under a parent that has just left the language, or two pages under each
     * other.
     *
     * @throws ValidationException when the parent is no longer valid (`parent_id`) or the record changed (`slug`)
     */
    public function lockEntries(?Entry $entry, ?Entry $parent, string $locale, ?int $group = null): void
    {
        $ids = array_values(array_filter([$entry?->id, $parent?->id]));

        if ($ids === [] && $group === null) {
            return;
        }

        // with the group's rows (trashed ones too: a shared write reaches them), in the one key order
        $also = $group === null ? null : function (Builder $query) use ($group): void {
            $query->where('entry_group_id', $group);
        };
        $live = SaveLock::rows(Entry::withTrashed(), 'id', $ids, ['id', 'locale', 'path', 'deleted_at'], $also)
            ->reject(fn (Entry $row): bool => $row->trashed());
        $ownPath = null;

        if ($entry?->exists) {
            $own = $live->get($entry->id);

            if ($own === null || $own->locale !== $entry->getOriginal('locale') || $own->path !== $entry->getOriginal('path')) {
                throw ValidationException::withMessages(['slug' => __('hata::content.entry.changed_meanwhile')]);
            }

            // In another language the record's old path means nothing (it has no descendants there).
            $ownPath = $own->locale === $locale ? $own->path : null;
        }

        if ($parent === null) {
            return;
        }

        $fresh = $live->get($parent->id);

        if ($fresh === null
            || $fresh->locale !== $locale
            || $fresh->path !== $parent->path
            || ($ownPath !== null && SaveLock::isAtOrBelow($fresh->path, $ownPath))) {
            throw ValidationException::withMessages(['parent_id' => __('hata::content.entry.parent_invalid')]);
        }
    }

    /**
     * `lockEntries()` of a record about to be saved through the resource engine: its row, its parent's (the `parent`
     * relation) and, with `$withGroup`, its group's rows.
     *
     * @throws ValidationException
     */
    public function lockForSave(Resource $resource, Model $record, bool $withGroup = false): void
    {
        $entry = self::entry($record);
        $parent = $entry->parent_id === null ? null : $entry->parent;

        $this->lockEntries($entry->exists ? $entry : null, $parent, $entry->locale, $withGroup ? $entry->entry_group_id : null);
    }

    /**
     * The slug checks and the path build: an empty slug is made from the title (`suggest()`), a slug reserved at the
     * top is refused, and the path is built under the parent. A saved record whose path changes is moved with what is
     * below it (`move()`, which stores it); a new one frees its path of a redirect.
     *
     * @throws ValidationException keyed `slug`
     */
    public function beforeSave(Resource $resource, Model $record): void
    {
        $entry = self::entry($record);
        $type = $entry->type();
        $parent = $entry->parent_id === null ? null : $entry->parent;
        $slug = (string) $entry->slug;

        if ($slug === '') {
            $slug = $this->suggest($type, $entry->locale, $parent, (string) $entry->title, $entry);
        }

        if ($slug === '' || $this->isReserved($type, $entry->locale, $parent, $slug)) {
            throw ValidationException::withMessages(['slug' => __('hata::content.slug.reserved')]);
        }

        $entry->slug = $slug;
        $path = $this->pathFor($type, $parent, $slug);

        if ($entry->exists && $entry->getOriginal('path') !== $path) {
            $this->move($entry, $path);

            return;
        }

        if (! $entry->exists) {
            EntryRedirect::query()->where('type', $entry->type)->where('locale', $entry->locale)->where('path', $path)->delete();
        }

        $entry->path = $path;
    }

    /**
     * Nothing: `beforeSave()` moved what is below a new path.
     */
    public function afterSave(Resource $resource, Model $record): void {}

    /**
     * The Address card's prefix: `/`, the language's prefix, the type's base and the parent's path, each followed by
     * `/`. Null for a type without addresses (a block type). The parent is the `parent` relation (one query when it is
     * not loaded).
     */
    public function prefix(Resource $resource, Model $record, string $locale): ?string
    {
        $entry = self::entry($record);
        $type = $entry->type();

        if (! $type->routable()) {
            return null;
        }

        $parent = $entry->parent_id === null ? null : $entry->parent;
        $segments = array_filter(
            [app(ContentLocales::class)->canonicalPrefix($locale), $type->base($locale), $parent?->path],
            fn (?string $segment): bool => $segment !== null && $segment !== '',
        );

        return '/'.implode('', array_map(fn (string $segment): string => trim($segment, '/').'/', $segments));
    }

    /**
     * @throws InvalidArgumentException when the record is not an entry
     */
    private static function entry(Model $record): Entry
    {
        return $record instanceof Entry ? $record : throw new InvalidArgumentException('EntryPaths writes the addresses of content records ('.Entry::class.'), not ['.$record::class.'].');
    }
}
