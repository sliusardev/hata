<?php

namespace Hata\Actions\Resources;

use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Database\Eloquent\Model;

/**
 * Deletes for good the records trashed more than `hata.content.trash_days` days ago in every resource with a trash
 * (`Resource::trashes()`), whatever the resource's `getEloquentQuery()` narrows, 200 per chunk, each chunk in its own
 * transaction (`ForceDeleteRecord::purge()`: media usages and rows, no hook or model event; one a foreign key still
 * refers to stays). No actor (decision 16): it runs from `hata:resources-prune-trash`, scheduled daily, and a
 * resource's list prunes its own at most once an hour (`forResource()`).
 */
class PruneRecordTrash
{
    private const int CHUNK = 200;

    public function __construct(
        private readonly Resources $resources,
        private readonly ForceDeleteRecord $forceDelete,
    ) {}

    /**
     * @return int How many records were deleted.
     */
    public function handle(): int
    {
        $removed = 0;
        $done = [];

        foreach ($this->resources->all() as $resource) {
            $model = $resource->newModel();
            // Two resources over one table prune it once.
            $table = $model->getConnectionName().'|'.$model->getTable();

            if (! $resource->trashes() || isset($done[$table])) {
                continue;
            }

            $done[$table] = true;
            $removed += $this->prune($model);
        }

        return $removed;
    }

    /**
     * Prunes one resource's model (a list's own prune).
     *
     * @return int How many records were deleted.
     */
    public function forResource(Resource $resource): int
    {
        return $resource->trashes() ? $this->prune($resource->newModel()) : 0;
    }

    private function prune(Model $model): int
    {
        $removed = 0;
        $model->newQueryWithoutScopes()
            ->where(RecordTrash::column($model), '<', now()->subDays((int) config('hata.content.trash_days')))
            ->select($model->getQualifiedKeyName())
            ->chunkById(self::CHUNK, function ($records) use ($model, &$removed): void {
                $removed += $this->forceDelete->purge($model, array_values($records->modelKeys()));
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $removed;
    }
}
