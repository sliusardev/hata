<?php

namespace Hata\Support\Content;

use Hata\Content\ContentType;
use Hata\Hata;
use Hata\Models\Entry;
use Hata\Models\EntryRedirect;
use Hata\Resources\RecordAddress;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Rules\EntrySlug;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\PublicSite\SaveLock;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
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
     * The slug a title gives in a language (the site's default when null); empty when the title has nothing to make
     * one from.
     */
    public function slugFrom(string $title, ?string $locale = null): string
    {
        return Slugs::from($title, $locale);
    }

    /**
     * The slug of a title with `-2`, `-3` and so on added while its path is taken (by a record of the same type
     * and language, trashed or not, or by a reserved name at the top level). `$ignore` is the record being
     * edited, which does not take its own path.
     */
    public function suggest(ContentType $type, string $locale, ?Entry $parent, string $title, ?Entry $ignore = null): string
    {
        $base = $this->slugFrom($title, $locale);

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
     * no base) and means something else: a reserved name, the base of any registered type or resource with public
     * pages in that language, or a path another source at the root holds (`PublicSources::rootHolder()`: a resource
     * at the root, one query per its model; none when no other source is at the root). A block type's slug is an internal name, never an address, so nothing is reserved for it.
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

        // the root is one address space: a path a resource at the root (or a module's source there) holds is taken
        return in_array($slug, $this->resources->publicBases($locale), true)
            || Hata::publicSources()->rootHolder($locale, $slug, except: ContentSource::KEY) !== null;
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

        $this->lockEntries($entry->exists ? $entry : null, $this->parentOf($entry), $entry->locale, $withGroup ? $entry->entry_group_id : null);
    }

    /**
     * The slug checks and the path build, for every save (a new record, a new slug, a new parent, a new language): an
     * empty slug is made from the title (`suggest()`), then `EntrySlug` checks it (the format, reserved at the top, the
     * path's length, a path another record of the type and language holds, trashed or not), and a move that would push
     * a record below past the column's length is refused (keyed `parent_id` when only the parent changed); the path
     * is built under the parent the record names now. A saved record whose path changes in its language is moved with what is below it (`move()`, which stores
     * it); one that changes language (it has nothing below it there) leaves its old path as a redirect
     * (`relocate()`); a new one frees its path of a redirect.
     *
     * @throws ValidationException keyed `slug` (or `parent_id`)
     */
    public function beforeSave(Resource $resource, Model $record): void
    {
        $entry = self::entry($record);
        $type = $entry->type();
        $parent = $this->parentOf($entry);
        $locale = (string) $entry->locale;
        $slug = (string) $entry->slug;

        if ($slug === '') {
            $slug = $this->suggest($type, $locale, $parent, (string) $entry->title, $entry);
        }

        // the format, the reserved words at the top, the path's length, a path another record holds (trashed too)
        Validator::make(['slug' => $slug], ['slug' => ['required', new EntrySlug($type, $locale, $parent, $entry)]])->validate();

        $path = $this->pathFor($type, $parent, $slug);
        $moved = $entry->exists && $entry->getOriginal('locale') !== $locale;

        // what is below a record that moves in its language must still fit the column: the slug's error, or the
        // parent's when only the parent changed
        if ($entry->exists && ! $moved && $type->hierarchical()
            && PathPrefix::overflows([$this->scope($type, $locale)], (string) $entry->getOriginal('path'), $path, EntrySlug::MAX_PATH)) {
            $key = $slug === $entry->getOriginal('slug') && $entry->isDirty('parent_id') ? 'parent_id' : 'slug';

            throw ValidationException::withMessages([$key => __('hata::content.slug.descendants_too_long', ['max' => EntrySlug::MAX_PATH])]);
        }

        $entry->slug = $slug;

        if ($moved) {
            $entry->locale = (string) $entry->getOriginal('locale');
            $entry->path = (string) $entry->getOriginal('path');
            $this->relocate($entry, $locale, $path);

            return;
        }

        if ($entry->exists && $entry->getOriginal('path') !== $path) {
            $this->move($entry, $path);

            return;
        }

        if (! $entry->exists) {
            EntryRedirect::query()->where('type', $entry->type)->where('locale', $locale)->where('path', $path)->delete();
        }

        $entry->path = $path;
    }

    /**
     * Nothing: `beforeSave()` moved what is below a new path.
     */
    public function afterSave(Resource $resource, Model $record): void {}

    /**
     * The Address card's prefix: `/`, the language's prefix, the type's base and the parent's path, each followed by
     * `/`. Null for a type without addresses (a block type). The parent's path comes from the record's stored path
     * while it keeps its parent and language (no query), else from the parent it names (one query when not loaded).
     */
    public function prefix(Resource $resource, Model $record, string $locale): ?string
    {
        $entry = self::entry($record);
        $type = $entry->type();

        if (! $type->routable()) {
            return null;
        }

        // the parent's path from the record's own stored one while it keeps its parent and language (no query)
        $kept = $entry->exists && ! $entry->isDirty(['parent_id', 'locale']) && is_string($entry->getOriginal('path'));
        $parentPath = $kept
            ? (str_contains((string) $entry->getOriginal('path'), '/') ? substr((string) $entry->getOriginal('path'), 0, (int) strrpos((string) $entry->getOriginal('path'), '/')) : null)
            : $this->parentOf($entry)?->path;
        $segments = array_filter(
            [app(ContentLocales::class)->canonicalPrefix($locale), $type->base($locale), $parentPath],
            fn (?string $segment): bool => $segment !== null && $segment !== '',
        );

        return '/'.implode('', array_map(fn (string $segment): string => trim($segment, '/').'/', $segments));
    }

    /**
     * A routable type's prefix at the top: `/`, the language's prefix and the base, each followed by `/`; null for a
     * block type.
     */
    public function root(Resource $resource, string $locale): ?string
    {
        if (! $resource instanceof ContentType || ! $resource->routable()) {
            return null;
        }

        $segments = array_filter([app(ContentLocales::class)->canonicalPrefix($locale), $resource->base($locale)], fn (?string $segment): bool => $segment !== null && $segment !== '');

        return '/'.implode('', array_map(fn (string $segment): string => trim($segment, '/').'/', $segments));
    }

    /**
     * The entries' unique index of a path: `(type, locale, path)`.
     *
     * @return list<string>
     */
    public function pathIndex(Resource $resource): array
    {
        return ['type', 'locale', 'path'];
    }

    /**
     * `parent_id` for a tree type.
     *
     * @return list<string>
     */
    public function parentKeys(Resource $resource, Model $record): array
    {
        return $resource->treeRelation() === null ? [] : ['parent_id'];
    }

    public function parentRelation(Resource $resource, Model $record): ?string
    {
        return $resource->treeRelation() !== null && $record->getAttribute('parent_id') !== null ? 'parent' : null;
    }

    /**
     * The parent the record names now: the loaded `parent` while it is still the one `parent_id` names, else read
     * (trashed or not) and kept on the record; null at the top.
     */
    private function parentOf(Entry $entry): ?Entry
    {
        $id = $entry->parent_id;

        if ($id === null) {
            return null;
        }

        $loaded = $entry->relationLoaded('parent') ? $entry->getRelation('parent') : null;

        if ($loaded instanceof Entry && (int) $loaded->id === (int) $id) {
            return $loaded;
        }

        $parent = Entry::withTrashed()->find($id);
        $entry->setRelation('parent', $parent);

        return $parent;
    }

    /**
     * @throws InvalidArgumentException when the record is not an entry
     */
    private static function entry(Model $record): Entry
    {
        return $record instanceof Entry ? $record : throw new InvalidArgumentException('EntryPaths writes the addresses of content records ('.Entry::class.'), not ['.$record::class.'].');
    }
}
