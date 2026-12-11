<?php

namespace Hata\Support\Resources;

use Hata\Actions\Resources\RecordTransaction;
use Hata\Events\ResourcePathsMoved;
use Hata\Models\ResourceRedirect;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PathPrefix;
use Hata\Support\PublicSite\Slugs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Slugs and paths of the records of resources with public pages (`Resource::publicAddress()`), the counterpart of
 * content's `EntryPaths`: a record's path is its parent's path and its slug (its slug alone at the base), unique in
 * its language across every resource that shares the base (`Resources::sharingBase()`), trashed records included.
 * The `HasPublicAddress` trait keeps it in step on every Eloquent save (`saving()`, `saved()`) and delete for good
 * (`deleting()`), so an import or a seeder gets what the admin gets; the purge of a trash, which runs no model event,
 * calls `purging()`. A record of a model without a registered public resource costs nothing: the registry is read in
 * memory and the hooks return.
 */
class ResourcePaths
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
     * Whether a record of a resource that shares the base (trashed or not, `$ignore` left out) holds the path in the
     * language (null: a resource without translations). One query per resource sharing the base, at most.
     */
    public function isTaken(Resource $resource, string $path, ?string $locale, ?Model $ignore = null): bool
    {
        foreach ($this->resources->sharingBase($resource) as $sharing) {
            if ($this->scope($sharing, $locale, $ignore)->where('path', $path)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The slug with `-2`, `-3` and so on added while the path it gives the record is taken (`isTaken()`; the record
     * itself does not take its own path). One query per resource sharing the base, whatever the number of tries.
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

        return Slugs::firstFree($slug, fn (string $candidate): bool => isset($taken[$this->join($parentPath, $candidate)]));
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
     * table, one delete and one insert. Runs inside the caller's transaction.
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
            $rows = $this->scope($below, $locale)->where('path', 'like', $oldPath.'/%')->pluck('path', $model->getKeyName());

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

            ResourceRedirect::query()->insert(array_map(fn (array $row): array => [
                'resource' => $row[0],
                'locale' => $locale,
                'path' => $row[2],
                'record_key' => $row[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], $moved));
        }

        ResourcePathsMoved::dispatch($resource->key(), $locale, $oldPath, $newPath);
    }

    /**
     * Before the parent is deleted for good: each of its direct children (its tree's, and the records of each resource
     * `under()` it), trashed ones included, leaves it for the base, at its slug (suffixed when taken), with the
     * records below it and a redirect from every old path, wherever the database would orphan them anyway: the
     * child's foreign key column is nullable and has no constraint or one `ON DELETE SET NULL`, which runs no model
     * event and would leave the paths behind (`detaches()`). Any other constraint is the site's to apply: a cascade
     * deletes the children with the parent, a restriction refuses the delete.
     */
    public function detachChildren(Resource $resource, Model $parent): void
    {
        $this->detachChildrenOf($resource, [$parent->getKey()]);
    }

    /**
     * Before records of a resource with public pages are deleted for good without model events (the purge of a trash,
     * `ForceDeleteRecord::purge()`): detaches their children (`detachChildren()`; a child deleted in the same batch
     * stays) and removes the redirects to them. Nothing for a model without a registered public resource.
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
     * The `saving` event of a record with public pages: makes its slug (`Resource::slugFor()` when empty, then
     * `Slugs::from()`, content's rule; the resource's key when nothing is left), builds its path and, when the path is new, changed or
     * the record leaves the trash or changes language, suffixes the slug while the path is taken (the admin validates
     * first, so it never sees the suffix). A save that changes neither the slug, the parent nor the language costs no
     * query.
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

        $slug = Slugs::from((string) $record->getAttribute('slug'));
        $slug = $slug !== '' ? $slug : Slugs::from($resource->slugFor($record));
        $slug = $slug !== '' ? $slug : $resource->key();
        $parentPath = $this->parentPath($resource, $record);

        if (is_string($stored) && $stored !== '' && $parentPath !== null && ($parentPath === $stored || str_starts_with($parentPath, $stored.'/'))) {
            throw new InvalidArgumentException("A record of the resource [{$resource->key()}] cannot be filed under itself or a record below it.");
        }

        if ($this->join($parentPath, $slug) !== $stored || $restoring || $record->isDirty('locale')) {
            $slug = $this->uniqueSlug($resource, $record, $slug);
        }

        $record->setAttribute('slug', $slug);
        $record->setAttribute('path', $this->join($parentPath, $slug));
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
            if ($resource::$model === $record::class) {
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
     * path yet (a record from before the columns) gives the path built from its own slug.
     */
    private function parentPath(Resource $resource, Model $record): ?string
    {
        $address = $this->resources->address($resource);
        $tree = $address?->treeRelation();
        $parent = $tree === null ? null : $this->related($record, $tree);
        $parentResource = $resource;

        if ($parent === null && $address?->parentRelation() !== null) {
            $parent = $this->related($record, $address->parentRelation());
            $parentResource = $this->parentResource($resource);
        }

        if ($parent === null || $parentResource === null) {
            return null;
        }

        $path = $parent->getAttribute('path');

        return is_string($path) && $path !== '' ? $path : $this->pathFor($parentResource, $parent);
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
     * The foreign keys that file the record under a parent.
     *
     * @return list<string>
     */
    private function parentKeys(Resource $resource, Model $record): array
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
        ResourceRedirect::query()
            ->whereIn('resource', array_map(fn (Resource $sharing): string => $sharing->key(), $this->resources->sharingBase($resource)))
            ->when($locale === null, fn (Builder $query) => $query->whereNull('locale'), fn (Builder $query) => $query->where('locale', $locale))
            ->whereIn('path', $paths)
            ->delete();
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
