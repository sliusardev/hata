<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Deletes for good every record of a resource's trash that its `getEloquentQuery()` reaches, 200 per chunk, each
 * chunk in its own transaction (`ForceDeleteRecord::purge()`: media usages and rows; one a foreign key still refers
 * to stays). Needs `delete`. The list's "Empty the trash".
 */
class EmptyRecordTrash
{
    private const int CHUNK = 200;

    public function __construct(private readonly ForceDeleteRecord $forceDelete) {}

    /**
     * @return int How many records were deleted.
     *
     * @throws AuthorizationException when the resource has no trash, or the user may not delete its records
     */
    public function handle(HataUser $actor, Resource $resource): int
    {
        if (! $resource->trashes() || ! $resource->allows('delete', $actor)) {
            throw new AuthorizationException;
        }

        $removed = 0;
        $model = $resource->newModel();

        RecordTrash::of($resource)
            ->select($model->getQualifiedKeyName())
            ->chunkById(self::CHUNK, function ($records) use ($model, &$removed): void {
                $removed += $this->forceDelete->purge($model, array_values($records->modelKeys()));
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $removed;
    }
}
