<?php

namespace Hata\Actions\Resources;

use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Resources\ResourceKind;
use Hata\Resources\Resources;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Database\Eloquent\Model;

/**
 * Deletes for good the records trashed more than `hata.content.trash_days` days ago in every resource with a trash
 * (`Resource::trashes()`), whatever the resource's `getEloquentQuery()` narrows, 200 per chunk, each chunk in its own
 * transaction (`ForceDeleteRecord::purge()`: media usages and rows, a public resource's children detached to the base
 * first and its redirects removed, the resource's `purging()` hook; no model event; one a foreign key still refers to
 * stays). A tree resource's trashed records below a pruned one go with it, whenever they were trashed. A table is
 * pruned once, whichever resources share it, except content's `entries`: each content type (block types too) prunes
 * its own rows (`addressScope()`), with its own subtree and `purging()` hook (the groups of translations left empty go,
 * and a block's placement with its group). A group (`ResourceGroup`) owns no rows and is skipped: its members are
 * pruned as themselves. A `trash_days` below 1 prunes nothing (a misconfiguration must not empty every trash). No
 * actor (decision 16): it runs from `hata:resources-prune-trash`, scheduled daily, and a resource's list prunes its
 * own at most once an hour (`forResource()`; a group's list prunes each of its `prunableMembers()`).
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

            // each content type its own rows of `entries`
            if ($resource->kind() === ResourceKind::Content) {
                $table .= '|'.$resource->key();
            }

            // a group's rows are its members', pruned as themselves
            if (! $resource->trashes() || $resource->isGroup() || isset($done[$table])) {
                continue;
            }

            $done[$table] = true;
            $removed += $this->prune($model, $resource);
        }

        return $removed;
    }

    /**
     * Prunes one resource's model (a list's own prune; a content type's own rows); a group's prunes each of its
     * `prunableMembers()`.
     *
     * @return int How many records were deleted.
     */
    public function forResource(Resource $resource): int
    {
        if ($resource instanceof ResourceGroup) {
            return array_sum(array_map($this->forResource(...), $resource->prunableMembers()));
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

        // The cutoff goes to the purge too, so a row restored and trashed again since this select is kept. A content
        // type's own rows of `entries` only.
        $query = $model->newQueryWithoutScopes();

        ($resource->kind() === ResourceKind::Content ? ResourcePaths::narrow($query, [$resource]) : $query)
            ->where(RecordTrash::column($model), '<', $cutoff)
            ->select($model->getQualifiedKeyName())
            ->chunkById(self::CHUNK, function ($records) use ($model, $cutoff, $resource, &$removed): void {
                $removed += $this->forceDelete->purge($model, array_values($records->modelKeys()), $cutoff, $resource);
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $removed;
    }
}
