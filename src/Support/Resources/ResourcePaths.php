<?php

namespace Hata\Support\Resources;

use Hata\Actions\Resources\RecordTransaction;
use Hata\Events\ResourcePathsMoved;
use Hata\Models\ResourceRedirect;
use Hata\Resources\RecordAddress;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Rules\PublicSlug;
use Hata\Rules\ResourceSlug;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\ReservedSlugs;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\PublicSite\SaveLock;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Slugs and paths of the records of resources with public pages (`Resource::publicAddress()`), the counterpart of
 * content's `EntryPaths`: a record's path is its parent's path and its slug (its slug alone at the base), unique in
 * its language across every resource that shares the base (`Resources::sharingBase()`), trashed records included.
 * The `HasPublicAddress` trait keeps it in step on every Eloquent save (`saving()`, `saved()`) and delete for good
 * (`deleting()`), so an import or a seeder gets what the admin gets; the purge of a trash, which runs no model event,
 * calls `purging()`. A record of a model without a registered public resource costs nothing: the registry is read in
 * memory and the hooks return. It is the address writer of a resource with public pages (`RecordAddress`,
 * `Resource::addressWriter()`): `SaveRecord` locks through it, checks the typed slug and asks the Address card's prefix.
 */
class ResourcePaths implements RecordAddress
{
    /**
     * Whether the children of a foreign key are detached before a delete for good, by `connection|table|column`.
     *
     * @var array<string, bool>
     */
    private array $detaching = [];

    public function __construct(private readonly Resources $resources) {}

    /**
     * The record's path from its slug: its parent's path + `/` + slug, or the slug alone at the base. The parent is
     * the tree's (`nestedIn()`) when the record has one, else the `under()` one; it is read through the relation, one
     * query when it is not loaded (a trashed parent still gives its path).
     */
    public function pathFor(Resource $resource, Model $record): string
    {
        return $this->join($this->parentPath($resource, $record), (string) $record->getAttribute('slug'));
    }

    /**
     * The record of a resource that shares the base (trashed or not, `$ignore` left out) that holds the path in the
     * language (null: a resource without translations), read with its key and, on a model with a trash, its deletion
     * time; null when the path is free. One query per resource sharing the base, at most.
     */
    public function holder(Resource $resource, string $path, ?string $locale, ?Model $ignore = null): ?Model
    {
        foreach ($this->resources->sharingBase($resource) as $sharing) {
            $model = $sharing->newModel();
            $columns = [$model->getKeyName(), ...(method_exists($model, 'getDeletedAtColumn') ? [$model->getDeletedAtColumn()] : [])];
            $holder = $this->scope($sharing, $locale, $ignore)->where('path', $path)->first($columns);

            if ($holder !== null) {
                return $holder;
            }
        }

        return null;
    }

    /**
     * Whether a slug may not be used where it sits: at the first level below the base, a reserved name
     * (`ReservedSlugs`), as content's records at the top of the address. Below a parent nothing is reserved. In
     * memory.
     */
    public function isReserved(?string $parentPath, string $slug): bool
    {
        return $parentPath === null && app(ReservedSlugs::class)->contains($slug);
    }

    /**
     * The slug with `-2`, `-3` and so on added while the path it gives the record is taken (`holder()`'s rule; the record
     * itself does not take its own path) or reserved (`isReserved()`). One query per resource sharing the base,
     * whatever the number of tries.
     */
    public function uniqueSlug(Resource $resource, Model $record, string $slug): string
    {
        $parentPath = $this->parentPath($resource, $record);
        $locale = $this->localeOf($resource, $record);
        $taken = [];

        foreach ($this->resources->sharingBase($resource) as $sharing) {
            foreach (Slugs::candidates($this->scope($sharing, $locale, $record), $this->join($parentPath, $slug))->pluck('path') as $path) {
                $taken[$path] = true;
            }
        }

        return Slugs::firstFree($slug, fn (string $candidate): bool => isset($taken[$this->join($parentPath, $candidate)]) || $this->isReserved($parentPath, $candidate));
    }

    /**
     * Gives the saved record a new path, without its model events (which would build the path from its slug again),
     * and moves everything below it (`moveDescendants()`). In a transaction (a savepoint inside the caller's). A path
     * the slug does not give lasts until the next save that changes the slug, the parent or the language, which builds
     * the path from the slug again (and moves the record there).
     */
    public function move(Resource $resource, Model $record, string $newPath, bool $keepOldPaths = true): void
    {
        $oldPath = $record->getOriginal('path');

        if ($oldPath === $newPath) {
            return;
        }

        RecordTransaction::run($record, function () use ($resource, $record, $oldPath, $newPath, $keepOldPaths): void {
            $values = ['path' => $newPath];

            if ($record->usesTimestamps() && $record->getUpdatedAtColumn() !== null) {
                $values[$record->getUpdatedAtColumn()] = $record->freshTimestampString();
            }

            $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->update($values);
            $record->setAttribute('path', $newPath);
            $record->syncOriginalAttribute('path');

            is_string($oldPath) && $oldPath !== ''
                ? $this->moveDescendants($resource, $record, $oldPath, $newPath, $keepOldPaths)
                : $this->forgetRedirectsAt($resource, $this->localeOf($resource, $record), [$newPath]);
        });
    }

    /**
     * After the record's own row moved from `$oldPath` to `$newPath`: gives every record below the old path the new
     * prefix, in the record's language, in this resource's table and in each resource under it (`PathPrefix::replace()`,
     * one `UPDATE` per table), trashed ones included; stores each old path as a redirect to its record, keyed by the
     * record's own resource (none with `$keepOldPaths = false`: a record restored from the trash, whose old addresses
     * answered nothing there); removes the redirects whose path a record now holds; and dispatches `ResourcePathsMoved`
     * after the commit. A fixed number of queries whatever the number of records below: a select and an update per
     * table, then a delete and an insert per `PathPrefix::CHUNK` (500) paths. Runs inside the caller's transaction.
     */
    public function moveDescendants(Resource $resource, Model $record, string $oldPath, string $newPath, bool $keepOldPaths = true): void
    {
        if ($oldPath === $newPath) {
            return;
        }

        $locale = $this->localeOf($resource, $record);
        /** @var list<array{string, int|string, string}> $moved resource key, record key, old path */
        $moved = [[$resource->key(), $record->getKey(), $oldPath]];

        foreach ($this->atOrBelow($resource) as $below) {
            $model = $below->newModel();
            // The record itself is left out: moved under a parent of another language, its new path may start with its old one.
            $self = $below->key() === $resource->key();
            $rows = $this->scope($below, $locale, $self ? $record : null)->where('path', 'like', $oldPath.'/%')->pluck('path', $model->getKeyName());

            if ($rows->isEmpty()) {
                continue;
            }

            PathPrefix::replace(
                $model->getConnection(),
                $model->getTable(),
                $oldPath,
                $newPath,
                $locale === null ? [] : ['locale' => $locale],
                $model->usesTimestamps() ? $model->getUpdatedAtColumn() : null,
                $self ? [$model->getKeyName() => $record->getKey()] : [],
            );

            foreach ($rows as $key => $path) {
                $moved[] = [$below->key(), $key, $path];
            }
        }

        $oldPaths = array_column($moved, 2);
        $newPaths = array_map(fn (string $path): string => $newPath.substr($path, strlen($oldPath)), $oldPaths);

        // A redirect at an old path is replaced too: with no language the unique index does not hold (NULLs differ).
        $this->forgetRedirectsAt($resource, $locale, $keepOldPaths ? [...$newPaths, ...$oldPaths] : $newPaths);

        if ($keepOldPaths) {
            $now = now();

            foreach (array_chunk($moved, PathPrefix::CHUNK) as $chunk) {
                ResourceRedirect::query()->insert(array_map(fn (array $row): array => [
                    'resource' => $row[0],
                    'locale' => $locale,
                    'path' => $row[2],
                    'record_key' => $row[1],
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        }

        ResourcePathsMoved::dispatch($resource->key(), $locale, $oldPath, $newPath);
    }

    /**
     * Before records of a resource with public pages are deleted for good without model events (the purge of a trash,
     * `ForceDeleteRecord::purge()`), and before one is deleted with them (`deleting()`): detaches their direct children
     * (`detachChildrenOf()`; a child deleted in the same batch stays) and removes the redirects to them. Nothing for a
     * model without a registered public resource.
     *
     * @param  list<int|string>  $keys
     */
    public function purging(Model $model, array $keys): void
    {
        $resource = $this->publicResourceOf($model);

        if ($resource === null || $keys === []) {
            return;
        }

        $this->detachChildrenOf($resource, $keys);
        ResourceRedirect::query()->where('resource', $resource->key())->whereIn('record_key', $keys)->delete();
    }

    /**
     * For `SaveRecord`'s transaction, before the record is written: locks the row of the record's parent (the one its
     * foreign keys name now, `parentRelation()`) and the record's own, and with `$withGroup` every row of its
     * translation group (a save that writes `shared()` values to them), and reads them fresh. One order for every
     * save: an `under()` parent's table first (its row), then the record's table in one key-ordered statement
     * (`SaveLock::rows()`: the group's rows, the record, a parent of its own tree), so two saves of one group, or of a
     * record and its parent, never hold a row each while waiting for the other's. The record must still have the
     * language and path it was loaded with (else a `slug` error: another save changed it meanwhile); the parent must
     * still exist (in the trash too), be in the record's language when it is being chosen or the language changes
     * (a record that keeps both stays saveable), and not be the record or a record below it (an error on the foreign
     * key, the field that chose it). The fresh parent is kept on the record, so its path is built
     * from the locked row. One query per table (one in all for a tree), none for a new record at the base without a
     * group to lock.
     *
     * @throws ValidationException keyed `slug` or by the parent's foreign key
     */
    public function lockForSave(Resource $resource, Model $record, bool $withGroup = false): void
    {
        $relation = $this->parentRelation($resource, $record);
        $belongsTo = $relation !== null ? $this->belongsTo($record, $relation) : null;
        $parentKey = $belongsTo !== null ? self::rowKey($record->getAttribute($belongsTo->getForeignKeyName())) : null;
        $ownKey = $record->exists ? self::rowKey($record->getKey()) : null;
        $sameTable = $belongsTo !== null && $belongsTo->getRelated()->getTable() === $record->getTable() && $belongsTo->getOwnerKeyName() === $record->getKeyName();
        $parent = null;

        if ($belongsTo !== null && $parentKey !== null && ! $sameTable) {
            $parent = SaveLock::rows($belongsTo->getRelated()->newQueryWithoutScopes(), $belongsTo->getOwnerKeyName(), [$parentKey])->first();
        }

        $own = null;
        $keys = array_values(array_filter([$ownKey, $sameTable ? $parentKey : null], fn (int|string|null $key): bool => $key !== null));
        $groupColumn = TranslationGroup::column($record);
        $group = $withGroup ? $record->getAttribute($groupColumn) : null;
        $also = (is_string($group) && $group !== '') || is_int($group) ? function (Builder $query) use ($record, $group, $groupColumn): void {
            $query->where($record->qualifyColumn($groupColumn), $group);
        } : null;

        if ($keys !== [] || $also !== null) {
            $rows = SaveLock::rows($record->newQueryWithoutScopes(), $record->getKeyName(), $keys, ['*'], $also);
            $own = $ownKey !== null ? $rows->get($ownKey) : null;
            $parent = $sameTable && $parentKey !== null ? $rows->get($parentKey) : $parent;
        }

        if ($ownKey !== null && ($own === null
            || ($resource->isTranslatable() && $own->getAttribute('locale') !== $record->getOriginal('locale'))
            || (string) $own->getAttribute('path') !== (string) $record->getOriginal('path'))) {
            throw ValidationException::withMessages(['slug' => __('hata::resources.form.address.changed_meanwhile')]);
        }

        if ($belongsTo === null) {
            return;
        }

        $locale = $this->localeOf($resource, $record);
        $foreignKey = $belongsTo->getForeignKeyName();
        $parentResource = $this->resourceFiledBy($resource, $relation);

        if (! $parent instanceof Model || $parentResource === null) {
            throw ValidationException::withMessages([$foreignKey => __('hata::resources.form.address.parent_gone')]);
        }

        // Only a parent being chosen, or a language being changed: a record kept as it was stays saveable.
        $choosing = ! $record->exists || $record->isDirty([$foreignKey, 'locale']);

        if ($choosing && $locale !== null && $parentResource->isTranslatable() && $parent->getAttribute('locale') !== $locale) {
            throw ValidationException::withMessages([$foreignKey => __('hata::resources.form.address.parent_language')]);
        }

        $ownPath = $own?->getAttribute('path');

        if ($parentResource->key() === $resource->key() && is_string($ownPath) && $ownPath !== '' && SaveLock::isAtOrBelow((string) $parent->getAttribute('path'), $ownPath)) {
            throw ValidationException::withMessages([$foreignKey => __('hata::resources.form.address.parent_below')]);
        }

        $record->setRelation($relation, $parent);
    }

    /**
     * The slug the Address card put on the record, when not empty, checked under the parent `lockForSave()` kept on
     * it (`ResourceSlug`: not reserved at the base, not held in the address space); an empty one is made from the
     * title on the save (`saving()`), which also builds the path.
     *
     * @throws ValidationException keyed `slug`
     */
    public function beforeSave(Resource $resource, Model $record): void
    {
        $slug = (string) $record->getAttribute('slug');

        if ($slug !== '') {
            Validator::make(['slug' => $slug], ['slug' => [new ResourceSlug($resource, $record)]])->validate();
        }
    }

    /**
     * Nothing: the model's `saved` event moves what is below a new path (`saved()`), for every save.
     */
    public function afterSave(Resource $resource, Model $record): void {}

    /**
     * The Address card's prefix in the language: `/`, the language's prefix, the base and the parent's path, each
     * followed by `/`. The parent's path comes from the record's own stored path while its parent keys are as stored
     * (no query), else from the parent they name (`parentPath()`, one query).
     */
    public function prefix(Resource $resource, Model $record, string $locale): string
    {
        $locales = app(ContentLocales::class);
        $root = '/'.implode('/', array_filter([$locales->canonicalPrefix($locale), $this->resources->baseFor($resource, $locale)], fn (?string $segment): bool => $segment !== null && $segment !== ''));
        $root = $root === '/' ? '/' : $root.'/';
        $stored = $record->exists ? $record->getAttribute('path') : null;
        $parentPath = is_string($stored) && $stored !== '' && ! $record->isDirty($this->parentKeys($resource, $record))
            ? (str_contains($stored, '/') ? substr($stored, 0, (int) strrpos($stored, '/')) : null)
            : $this->parentPath($resource, $record);

        return $root.($parentPath !== null && $parentPath !== '' ? $parentPath.'/' : '');
    }

    /**
     * `/`, the language's prefix and the base, each followed by `/`; null when the resource has no base in the
     * language. In memory.
     */
    public function root(Resource $resource, string $locale): ?string
    {
        $base = $this->resources->baseFor($resource, $locale);

        if ($base === null) {
            return null;
        }

        $root = '/'.implode('/', array_filter([app(ContentLocales::class)->canonicalPrefix($locale), $base], fn (?string $segment): bool => $segment !== null && $segment !== ''));

        return $root === '/' ? '/' : $root.'/';
    }

    /**
     * A row's key as a lock reads it: an integer or a string, else null.
     */
    private static function rowKey(mixed $key): int|string|null
    {
        return is_int($key) || (is_string($key) && $key !== '') ? $key : null;
    }

    /**
     * Whether any record is filed under the record (its tree's children and the records of each resource `under()`
     * it), trashed ones included. One query per such relation, at most.
     */
    private function hasChildren(Resource $resource, Model $record): bool
    {
        foreach ($this->childRelations($resource) as [$child, $relation]) {
            $model = $child->newModel();

            if ($model->newQueryWithoutScopes()->where($model->qualifyColumn($this->belongsTo($model, $relation)->getForeignKeyName()), $record->getKey())->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The `saving` event of a record with public pages: makes its slug (`Resource::slugFor()` when empty, then
     * `Slugs::from()`, content's rule; the resource's key when nothing is left), builds its path and, when the path is new, changed or
     * the record leaves the trash or changes language, suffixes the slug while the path is taken or reserved (the
     * admin validates first, so it never sees the suffix). A saved record does not change language while records are
     * filed under it (a `locale` validation error: they would stay in the old one); a record is never filed under
     * itself or a record below it in its language. A rename or a move that would give a record below a path over
     * `PublicSlug::MAX_PATH` characters is a `slug` validation error (`PathPrefix::overflows()`, content's check: one
     * query per table below, only when the path changes). A save that changes neither the slug, the parent nor the
     * language costs no query.
     */
    public function saving(Model $record): void
    {
        $resource = $this->publicResourceOf($record);

        if ($resource === null) {
            return;
        }

        $stored = $record->getOriginal('path');
        $restoring = $this->isRestoring($record, dirty: true);

        if ($record->exists && is_string($stored) && $stored !== '' && ! $restoring && ! $record->isDirty(['slug', 'locale', ...$this->parentKeys($resource, $record)])) {
            return;
        }

        if ($record->exists && $record->isDirty('locale') && $this->hasChildren($resource, $record)) {
            throw ValidationException::withMessages(['locale' => __('hata::resources.form.address.locale_has_children')]);
        }

        $slug = $this->slugOf($resource, $record);
        [$parent, $parentResource] = $this->parentOf($resource, $record);
        $parentPath = $this->pathOfParent($parent, $parentResource);

        // Only a parent of the record's own tree, in its language, can be the record or below it: paths are per language.
        if (is_string($stored) && $stored !== '' && $parent !== null && $parentPath !== null && $parentResource?->key() === $resource->key()
            && $this->localeOf($resource, $parent) === $this->localeOf($resource, $record) && SaveLock::isAtOrBelow($parentPath, $stored)) {
            throw new InvalidArgumentException("A record of the resource [{$resource->key()}] cannot be filed under itself or a record below it.");
        }

        if ($this->join($parentPath, $slug) !== $stored || $restoring || $record->isDirty('locale')) {
            $slug = $this->uniqueSlug($resource, $record, $slug);
        }

        $locale = $this->localeOf($resource, $record);

        if ($record->exists && is_string($stored) && PathPrefix::overflows(
            array_map(fn (Resource $below): Builder => $this->scope($below, $locale), $this->atOrBelow($resource)),
            $stored,
            $this->join($parentPath, $slug),
            PublicSlug::MAX_PATH,
        )) {
            throw ValidationException::withMessages(['slug' => __('hata::resources.form.slug.descendants_too_long', ['max' => PublicSlug::MAX_PATH])]);
        }

        $record->setAttribute('slug', $slug);
        $record->setAttribute('path', $this->join($parentPath, $slug));
    }

    /**
     * The slug a record is saved with before its uniqueness is checked: its own made a slug, else the slug of
     * `Resource::slugFor()` (its title by default), else the resource's key. In memory.
     */
    public function slugOf(Resource $resource, Model $record): string
    {
        $locale = $this->localeOf($resource, $record);
        $slug = Slugs::from((string) $record->getAttribute('slug'), $locale);
        $slug = $slug !== '' ? $slug : Slugs::from($resource->slugFor($record), $locale);

        return $slug !== '' ? $slug : $resource->key();
    }

    /**
     * For `hata:resources-paths`, a stored record's slug (`slugOf()`) and path built again from its parent's path,
     * written without model events, redirects or moving anything below (the command walks the records roots first,
     * so each parent's path is current when its children are built). A path that changes takes a free slug
     * (`uniqueSlug()`), as `saving()` does: an existing slug is made a slug again and suffixed on a clash. Nothing is
     * written, and no query is made, for a record whose slug and path are already right and whose parent is loaded.
     * Returns whether it was written, or null when the path it would get is longer than `PublicSlug::MAX_PATH` (the
     * column's length): nothing is written then.
     */
    public function refill(Resource $resource, Model $record): ?bool
    {
        $slug = $this->slugOf($resource, $record);
        $parentPath = $this->parentPath($resource, $record);
        $stored = $record->getAttribute('path');

        if ($this->join($parentPath, $slug) !== $stored) {
            $slug = $this->uniqueSlug($resource, $record, $slug);
        }

        $values = ['slug' => $slug, 'path' => $this->join($parentPath, $slug)];

        if (strlen($values['path']) > PublicSlug::MAX_PATH) {
            return null;
        }

        if ($values['path'] === $stored && $slug === $record->getAttribute('slug')) {
            return false;
        }

        if ($record->usesTimestamps() && $record->getUpdatedAtColumn() !== null) {
            // the sitemap's Last-Modified follows the new address
            $values[$record->getUpdatedAtColumn()] = $record->freshTimestampString();
        }

        $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->update($values);
        $record->forceFill($values)->syncOriginal();

        return true;
    }

    /**
     * The `saved` event: when the path changed, moves the records below it and keeps the old paths
     * (`moveDescendants()`, no redirects for a record just restored); a record that had no path frees its new one of
     * any redirect.
     */
    public function saved(Model $record): void
    {
        $resource = $this->publicResourceOf($record);
        $old = $record->getOriginal('path');
        $new = $record->getAttribute('path');

        if ($resource === null || $old === $new || ! is_string($new)) {
            return;
        }

        if (! is_string($old) || $old === '') {
            $this->forgetRedirectsAt($resource, $this->localeOf($resource, $record), [$new]);

            return;
        }

        $this->moveDescendants($resource, $record, $old, $new, ! $this->isRestoring($record, dirty: false));
    }

    /**
     * The `deleting` event: a delete for good (not a move to the trash) detaches the record's children and removes
     * the redirects to it (`purging()`).
     */
    public function deleting(Model $record): void
    {
        if (method_exists($record, 'isForceDeleting') && ! $record->isForceDeleting()) {
            return;
        }

        $this->purging($record, [$record->getKey()]);
    }

    /**
     * The registered resource with public pages of the record's model (exactly its class), if any, whatever other
     * resource the model has in the admin. In memory.
     */
    public function publicResourceOf(Model $record): ?Resource
    {
        foreach ($this->resources->publicResources() as $resource) {
            if ($resource::getModel() === $record::class) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * The language a record's path is unique in: its own (the site's default before `Translatable` fills it on
     * create), or null for a resource without translations.
     */
    public function localeOf(Resource $resource, Model $record): ?string
    {
        if (! $resource->isTranslatable()) {
            return null;
        }

        $locale = $record->getAttribute('locale');

        return is_string($locale) && $locale !== '' ? $locale : app(ContentLocales::class)->defaultCode();
    }

    /**
     * Before the parents are deleted for good: each of their direct children (their tree's, and the records of each
     * resource `under()` them), trashed ones included, leaves them for the base, at its slug (suffixed when taken),
     * with the records below it and a redirect from every old path, wherever the database would orphan them anyway:
     * the child's foreign key column is nullable and has no constraint or one `ON DELETE SET NULL`, which runs no
     * model event and would leave the paths behind (`detaches()`). Any other constraint is the site's to apply: a
     * cascade deletes the children with the parent, a restriction refuses the delete. One Eloquent save per child
     * (about five queries, plus its own move): paid only by a delete for good.
     *
     * @param  list<int|string>  $keys
     */
    private function detachChildrenOf(Resource $resource, array $keys): void
    {
        foreach ($this->childRelations($resource) as [$child, $relation]) {
            $model = $child->newModel();
            $foreignKey = $this->belongsTo($model, $relation)->getForeignKeyName();

            if (! $this->detaches($model, $foreignKey)) {
                continue;
            }

            $model->newQueryWithoutScopes()
                ->whereIn($model->qualifyColumn($foreignKey), $keys)
                ->when($child->key() === $resource->key(), fn (Builder $query) => $query->whereKeyNot($keys))
                ->get()
                ->each(function (Model $record) use ($foreignKey, $relation): void {
                    $record->setAttribute($foreignKey, null);
                    $record->setRelation($relation, null);
                    $record->save();
                });
        }
    }

    /**
     * Whether a delete for good of the parent would leave the children of this foreign key orphaned without Hata: the
     * column is nullable, and no constraint covers it or one sets it to null on delete. Read from the schema once per
     * table and column in a request (two queries, paid only by a delete for good).
     */
    private function detaches(Model $model, string $foreignKey): bool
    {
        $id = $model->getConnectionName().'|'.$model->getTable().'|'.$foreignKey;

        if (isset($this->detaching[$id])) {
            return $this->detaching[$id];
        }

        $schema = Schema::connection($model->getConnectionName());
        $nullable = array_any($schema->getColumns($model->getTable()), fn (array $column): bool => $column['name'] === $foreignKey && $column['nullable']);
        $constraint = array_find($schema->getForeignKeys($model->getTable()), fn (array $key): bool => $key['columns'] === [$foreignKey]);

        return $this->detaching[$id] = $nullable && ($constraint === null || $constraint['on_delete'] === 'set null');
    }

    /**
     * The resources whose records may be the resource's children, with the relation that files them: its own tree, then
     * each resource `under()` it.
     *
     * @return list<array{resource, string}>
     */
    private function childRelations(Resource $resource): array
    {
        $relations = [];
        $tree = $this->resources->address($resource)?->treeRelation();

        if ($tree !== null) {
            $relations[] = [$resource, $tree];
        }

        foreach ($this->resources->publicResources() as $public) {
            $address = $this->resources->address($public);

            if ($address?->parentResource() === $resource::class && $address->parentRelation() !== null) {
                $relations[] = [$public, $address->parentRelation()];
            }
        }

        return $relations;
    }

    /**
     * The resource and every resource under it at any depth (its records' paths start with this one's records').
     *
     * @return list<resource>
     */
    private function atOrBelow(Resource $resource): array
    {
        return array_values(array_filter($this->resources->sharingBase($resource), function (Resource $sharing) use ($resource): bool {
            for ($current = $sharing; $current !== null; $current = $this->parentResource($current)) {
                if ($current->key() === $resource->key()) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function parentResource(Resource $resource): ?Resource
    {
        $class = $this->resources->address($resource)?->parentResource();

        return $class === null ? null : $this->resources->byClass($class);
    }

    /**
     * The path of the record's parent (the tree's, else the `under()` one), or null at the base. A parent without a
     * path yet (a record from before the columns) gives the path built from its own slug. One query when the parent
     * is not loaded (`related()`), none at the base.
     */
    public function parentPath(Resource $resource, Model $record): ?string
    {
        return $this->pathOfParent(...$this->parentOf($resource, $record));
    }

    private function pathOfParent(?Model $parent, ?Resource $parentResource): ?string
    {
        if ($parent === null || $parentResource === null) {
            return null;
        }

        $path = $parent->getAttribute('path');

        return is_string($path) && $path !== '' ? $path : $this->pathFor($parentResource, $parent);
    }

    /**
     * The relation that files the record under a parent now (its tree's when its foreign key holds one, else the
     * `under()` one when its key holds one), or null at the base. In memory.
     */
    public function parentRelation(Resource $resource, Model $record): ?string
    {
        $address = $this->resources->address($resource);

        foreach ([$address?->treeRelation(), $address?->parentRelation()] as $relation) {
            if ($relation !== null && $record->getAttribute($this->belongsTo($record, $relation)->getForeignKeyName()) !== null) {
                return $relation;
            }
        }

        return null;
    }

    /**
     * The record's parent and its resource (`parentRelation()`), the parent read through `related()`; nulls at the
     * base.
     *
     * @return array{Model|null, resource|null}
     */
    private function parentOf(Resource $resource, Model $record): array
    {
        $relation = $this->parentRelation($resource, $record);

        if ($relation === null) {
            return [null, null];
        }

        return [$this->related($record, $relation), $this->resourceFiledBy($resource, $relation)];
    }

    /**
     * The resource of the parents the relation files the resource's records under: itself for its tree's, else the
     * `under()` one.
     */
    private function resourceFiledBy(Resource $resource, string $relation): ?Resource
    {
        return $relation === $this->resources->address($resource)?->treeRelation() ? $resource : $this->parentResource($resource);
    }

    /**
     * The record's parent through the `BelongsTo` relation: the loaded one when it is still the one the foreign key
     * names, else read (trashed or not) and kept on the record.
     */
    private function related(Model $record, string $relation): ?Model
    {
        $belongsTo = $this->belongsTo($record, $relation);
        $key = $record->getAttribute($belongsTo->getForeignKeyName());

        if ($key === null) {
            return null;
        }

        $loaded = $record->relationLoaded($relation) ? $record->getRelation($relation) : null;

        if ($loaded instanceof Model && (string) $loaded->getAttribute($belongsTo->getOwnerKeyName()) === (string) $key) {
            return $loaded;
        }

        $parent = $belongsTo->getRelated()->newQueryWithoutScopes()->where($belongsTo->getOwnerKeyName(), $key)->first();
        $record->setRelation($relation, $parent);

        return $parent;
    }

    /**
     * `sluggable()`'s unique index: `(locale, path)` for a translatable resource, else `(path)`.
     *
     * @return list<string>
     */
    public function pathIndex(Resource $resource): array
    {
        return $resource->isTranslatable() ? ['locale', 'path'] : ['path'];
    }

    /**
     * The foreign keys that file the record under a parent (its tree's, the `under()` one's). In memory.
     *
     * @return list<string>
     */
    public function parentKeys(Resource $resource, Model $record): array
    {
        $address = $this->resources->address($resource);

        return array_map(
            fn (string $relation): string => $this->belongsTo($record, $relation)->getForeignKeyName(),
            array_values(array_filter([$address?->treeRelation(), $address?->parentRelation()])),
        );
    }

    /**
     * @return BelongsTo<Model, Model>
     */
    private function belongsTo(Model $model, string $relation): BelongsTo
    {
        /** @var BelongsTo<Model, Model> */
        return $model->{$relation}();
    }

    /**
     * Records of the resource in the language (every record for a resource without translations), trashed ones
     * included, except `$ignore`.
     *
     * @return Builder<Model>
     */
    private function scope(Resource $resource, ?string $locale, ?Model $ignore = null): Builder
    {
        $model = $resource->newModel();

        return $model->newQueryWithoutScopes()
            ->when($locale !== null, fn (Builder $query) => $query->where($model->qualifyColumn('locale'), $locale))
            ->when($ignore !== null && $ignore->exists && $ignore::class === $model::class, fn (Builder $query) => $query->whereKeyNot($ignore?->getKey()));
    }

    /**
     * Removes the redirects at these paths in the language, of every resource that shares the base (one address
     * space): a path a record holds answers with the record.
     *
     * @param  list<string>  $paths
     */
    private function forgetRedirectsAt(Resource $resource, ?string $locale, array $paths): void
    {
        $keys = array_map(fn (Resource $sharing): string => $sharing->key(), $this->resources->sharingBase($resource));

        foreach (array_chunk($paths, PathPrefix::CHUNK) as $chunk) {
            ResourceRedirect::query()
                ->whereIn('resource', $keys)
                ->when($locale === null, fn (Builder $query) => $query->whereNull('locale'), fn (Builder $query) => $query->where('locale', $locale))
                ->whereIn('path', $chunk)
                ->delete();
        }
    }

    /**
     * Whether the record is leaving the trash: before the write, its deletion time is being cleared (`$dirty`); after
     * it, it was just cleared.
     */
    private function isRestoring(Model $record, bool $dirty): bool
    {
        if (! method_exists($record, 'getDeletedAtColumn')) {
            return false;
        }

        $column = $record->getDeletedAtColumn();

        return $record->getAttribute($column) === null && ($dirty ? $record->exists && $record->isDirty($column) : $record->wasChanged($column));
    }

    private function join(?string $parentPath, string $slug): string
    {
        return $parentPath === null ? $slug : $parentPath.'/'.$slug;
    }
}
