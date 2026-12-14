<?php

namespace Hata\Actions\Resources;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Deletes for good every record of a resource's trash that its `getEloquentQuery()` reaches, 200 per chunk, each
 * chunk in its own transaction (`ForceDeleteRecord::purge()`: media usages and rows, a public resource's children detached to the base first; one a
 * foreign key still refers to stays). Needs `delete`. The list's "Empty the trash", which hands over its filters (`$narrow`), so only what the
 * Trash tab shows is emptied (a tree resource's trashed records below them go too, and the resource's `purging()`
 * hook runs: a content type's list empties its trash here).
 */
class EmptyRecordTrash
{
    private const int CHUNK = 200;

    public function __construct(private readonly ForceDeleteRecord $forceDelete) {}

    /**
     * @param  (Closure(Builder<Model>): mixed)|null  $narrow  Narrows the trash further (the list's filters).
     * @return int How many records were deleted.
     *
     * @throws AuthorizationException when the resource has no trash, or the user may not delete its records
     */
    public function handle(HataUser $actor, Resource $resource, ?Closure $narrow = null): int
    {
        if (! $resource->trashes() || ! $resource->allows('delete', $actor)) {
            throw new AuthorizationException;
        }

        $removed = 0;
        $model = $resource->newModel();

        $query = RecordTrash::of($resource);

        if ($narrow !== null) {
            $narrow($query);
        }

        $query->reorder()
            ->select($model->getQualifiedKeyName())
            ->chunkById(self::CHUNK, function ($records) use ($model, $resource, &$removed): void {
                $removed += $this->forceDelete->purge($model, array_values($records->modelKeys()), resource: $resource);
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $removed;
    }
}
