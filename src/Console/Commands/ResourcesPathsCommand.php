<?php

namespace Hata\Console\Commands;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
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
 * one resource with public pages or for all of them (in the order they registered: a resource before those under it),
 * roots first: a tree level by level, each record's parent read in the same eager load per chunk (`ResourcePaths::refill()`:
 * an empty slug made from the title, a taken path suffixed, no redirect stored). Every row is read through the model
 * (neither the global scopes nor the trash narrow it), 500 at a time. Safe to run again: a record already right is not
 * written.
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
            [$written, $checked] = $this->fill($resources, $paths, $resource);

            $this->components->info("Built the paths of {$written} of {$checked} records of [{$resource->key()}].");
        }

        return self::SUCCESS;
    }

    /**
     * The resource's records, roots first: those without a parent in the tree (all of them without a tree), then the
     * children of the level before, until a level is empty.
     *
     * @return array{int, int} the records written and the records checked
     */
    private function fill(Resources $resources, ResourcePaths $paths, Resource $resource): array
    {
        $address = $resources->address($resource);
        $model = $resource->newModel();
        $tree = $address?->treeRelation();
        $treeKey = $tree === null ? null : $this->belongsTo($model, $tree)->getQualifiedForeignKeyName();
        // the parents (trashed or not) come with each chunk, so a record's parent path costs no query of its own
        $with = array_fill_keys(array_values(array_filter([$tree, $address?->parentRelation()])), fn ($query) => $query->withoutGlobalScopes());
        $query = fn (): Builder => $model->newQueryWithoutScopes()->with($with);
        $counts = [0, 0];

        $level = $this->level($paths, $resource, $treeKey === null ? $query() : $query()->whereNull($treeKey), $counts, keepKeys: $treeKey !== null);

        while ($treeKey !== null && $level !== []) {
            $next = [];

            foreach (array_chunk($level, 1000) as $parents) {
                $next = [...$next, ...$this->level($paths, $resource, $query()->whereIn($treeKey, $parents), $counts, keepKeys: true)];
            }

            $level = $next;
        }

        return $counts;
    }

    /**
     * Builds the paths of the records of one level, a chunk at a time, and gives their keys (for the next level).
     *
     * @param  Builder<Model>  $query
     * @param  array{int, int}  $counts  the records written and checked so far
     * @return list<int|string>
     */
    private function level(ResourcePaths $paths, Resource $resource, Builder $query, array &$counts, bool $keepKeys): array
    {
        $keys = [];

        $query->chunkById(self::CHUNK, function (Collection $records) use ($paths, $resource, &$counts, &$keys, $keepKeys): void {
            foreach ($records as $record) {
                /** @var Model $record */
                $counts[1]++;

                if ($paths->refill($resource, $record)) {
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
