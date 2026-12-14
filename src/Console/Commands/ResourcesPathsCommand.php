<?php

namespace Hata\Console\Commands;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Rules\PublicSlug;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record saved through Eloquent keeps its slug and path itself (`HasPublicAddress`), but rows written around it (an
 * `insert()`, an import, a table that just got `sluggable()`) have none, so they have no page. This builds them for
 * one resource with public pages or for all of them (in the order they registered: content's types, then the site's
 * resources, a resource before those under it), roots first: a tree level by level, each record's parent read in the same eager load per chunk (`ResourcePaths::refill()`:
 * an empty slug made from the title, a taken path suffixed, no redirect stored). Every row is read through the model
 * (neither the global scopes nor the trash narrow it), 500 at a time. As `ResourcePaths::saving()` does, an existing slug is made a
 * slug again and suffixed on a clash. A row whose path would pass `PublicSlug::MAX_PATH` is skipped with a warning
 * naming it, and the rows no root leads to (a missing parent, a cycle) are counted. Safe to run again: a record
 * already right is not written.
 */
#[Signature('hata:resources-paths {resource? : The key of one resource with public pages; every one when left out}')]
#[Description('Build the slugs and paths of the records of resources with public pages (after an import or a raw insert)')]
class ResourcesPathsCommand extends Command
{
    private const int CHUNK = 500;

    public function handle(Resources $resources, ResourcePaths $paths): int
    {
        $key = $this->argument('resource');
        $targets = $resources->publicResources();

        if (is_string($key)) {
            $resource = $resources->find($key);

            if ($resource === null || ! $resource->hasPublicPages()) {
                $this->components->error("Unknown resource with public pages [{$key}].");

                return self::FAILURE;
            }

            $targets = [$resource];
        }

        if ($targets === []) {
            $this->components->info('No resource has public pages.');

            return self::SUCCESS;
        }

        foreach ($targets as $resource) {
            [$written, $checked, $tooLong] = $this->fill($resources, $paths, $resource);
            // a row a tree never reaches from a root: its parent is missing, or the parents form a cycle
            $unreached = ResourcePaths::narrow($resource->newModel()->newQueryWithoutScopes(), [$resource])->count() - $checked;

            foreach ($tooLong as $recordKey) {
                $this->components->warn("Skipped the record [{$recordKey}] of [{$resource->key()}]: its path would be longer than ".PublicSlug::MAX_PATH.' characters.');
            }

            $this->components->info("Built the paths of {$written} of {$checked} records of [{$resource->key()}]; {$unreached} not reached from a root.");
        }

        return self::SUCCESS;
    }

    /**
     * The resource's records, roots first: those without a parent in the tree (all of them without a tree), then the
     * children of the level before, until a level is empty.
     *
     * @return array{int, int, list<int|string>} the records written, the records checked, and the keys of those
     *                                           skipped because their path would be too long
     */
    private function fill(Resources $resources, ResourcePaths $paths, Resource $resource): array
    {
        $address = $resources->address($resource);
        $model = $resource->newModel();
        $tree = $address?->treeRelation();
        $treeKey = $tree === null ? null : $this->belongsTo($model, $tree)->getQualifiedForeignKeyName();
        // the parents (trashed or not) come with each chunk, so a record's parent path costs no query of its own
        $with = array_fill_keys(array_values(array_filter([$tree, $address?->parentRelation()])), fn ($query) => $query->withoutGlobalScopes());
        // a shared table (content's `entries`) narrowed to the resource's rows (`addressScope()`)
        $query = fn (): Builder => ResourcePaths::narrow($model->newQueryWithoutScopes(), [$resource])->with($with);
        $counts = [0, 0];
        $tooLong = [];

        $level = $this->level($paths, $resource, $treeKey === null ? $query() : $query()->whereNull($treeKey), $counts, $tooLong, keepKeys: $treeKey !== null);

        while ($treeKey !== null && $level !== []) {
            $next = [];

            foreach (array_chunk($level, 1000) as $parents) {
                $next = [...$next, ...$this->level($paths, $resource, $query()->whereIn($treeKey, $parents), $counts, $tooLong, keepKeys: true)];
            }

            $level = $next;
        }

        return [...$counts, $tooLong];
    }

    /**
     * Builds the paths of the records of one level, a chunk at a time, and gives their keys (for the next level).
     *
     * @param  Builder<Model>  $query
     * @param  array{int, int}  $counts  the records written and checked so far
     * @param  list<int|string>  $tooLong  the keys skipped so far because their path would be too long
     * @return list<int|string>
     */
    private function level(ResourcePaths $paths, Resource $resource, Builder $query, array &$counts, array &$tooLong, bool $keepKeys): array
    {
        $keys = [];

        $query->chunkById(self::CHUNK, function (Collection $records) use ($paths, $resource, &$counts, &$tooLong, &$keys, $keepKeys): void {
            foreach ($records as $record) {
                /** @var Model $record */
                $counts[1]++;

                $written = $paths->refill($resource, $record);

                if ($written === null) {
                    $tooLong[] = $record->getKey();
                } elseif ($written) {
                    $counts[0]++;
                }

                if ($keepKeys) {
                    $keys[] = $record->getKey();
                }
            }
        });

        return $keys;
    }

    /**
     * @return BelongsTo<Model, Model>
     */
    private function belongsTo(Model $model, string $relation): BelongsTo
    {
        /** @var BelongsTo<Model, Model> */
        return $model->{$relation}();
    }
}
