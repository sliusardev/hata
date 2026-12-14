<?php

namespace Hata\Actions\Resources;

use Hata\Actions\Content\PruneEntryTrash;
use Hata\Resources\Resource;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Database\Eloquent\Model;

/**
 * Deletes for good the records trashed more than `hata.content.trash_days` days ago in every resource with a trash
 * (`Resource::trashes()`), whatever the resource's `getEloquentQuery()` narrows, 200 per chunk, each chunk in its own
 * transaction (`ForceDeleteRecord::purge()`: media usages and rows, a public resource's children detached to the base first, no hook
 * or model event; one a foreign key still
 * refers to stays). A `trash_days` below 1 prunes nothing (a misconfiguration must not empty every trash). No actor (decision 16): it runs from `hata:resources-prune-trash`, scheduled daily, and a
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
        if (self::days() < 1) {
            return 0;
        }

        $removed = 0;
        $done = [];

        foreach ($this->resources->all() as $resource) {
            $model = $resource->newModel();
            // Two resources over one table prune it once.
            $table = $model->getConnectionName().'|'.$model->getTable();

            // the entries' trash is content's own prune (`PruneEntryTrash`): its subtree rule is content's
            if (! $resource->trashes() || $resource->kind() === ResourceKind::Content || isset($done[$table])) {
                continue;
            }

            $done[$table] = true;
            $removed += $this->prune($model, $resource);
        }

        return $removed;
    }

    /**
     * Prunes one resource's model (a list's own prune); a content type's list prunes the entries' trash, content's own
     * (`PruneEntryTrash`).
     *
     * @return int How many records were deleted.
     */
    public function forResource(Resource $resource): int
    {
        if ($resource->kind() === ResourceKind::Content) {
            return app(PruneEntryTrash::class)->handle();
        }

        return $resource->trashes() && self::days() >= 1 ? $this->prune($resource->newModel(), $resource) : 0;
    }

    private static function days(): int
    {
        return (int) config('hata.content.trash_days');
    }

    private function prune(Model $model, Resource $resource): int
    {
        $removed = 0;
        $cutoff = now()->subDays(self::days());

        // The cutoff goes to the purge too, so a row restored and trashed again since this select is kept.
        $model->newQueryWithoutScopes()
            ->where(RecordTrash::column($model), '<', $cutoff)
            ->select($model->getQualifiedKeyName())
            ->chunkById(self::CHUNK, function ($records) use ($model, $cutoff, $resource, &$removed): void {
                $removed += $this->forceDelete->purge($model, array_values($records->modelKeys()), $cutoff, $resource);
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $removed;
    }
}
