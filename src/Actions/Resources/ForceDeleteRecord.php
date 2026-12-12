<?php

namespace Hata\Actions\Resources;

use Carbon\CarbonInterface;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Deletes for good a record of a resource with a trash (`Resource::trashes()`) that is in the trash: its media usages
 * and the row, in one transaction (the model's own `forceDelete()`, so its events run; the resource's `deleting()`
 * hook ran when it was trashed and does not run again). A row other rows still point at (a foreign key refuses the
 * delete) is kept in the trash, and the refusal says the record is in use; what points at it otherwise follows the
 * site's own foreign keys. A record with public pages first detaches the children the database would orphan (a
 * nullable foreign key with no constraint or `ON DELETE SET NULL`) to the base, through its model's `deleting` event
 * (`HasPublicAddress`, `ResourcePaths::deleting()`); a cascade or a restriction applies as before. Needs
 * `delete`, and is refused with the resource's `deletionDenial()` when it gives one (as `DeleteRecord` is); the
 * purge of `EmptyRecordTrash` and `PruneRecordTrash` bypasses it, as it bypasses the model events. Also the handler of Hata's row and bulk `force-delete` in a resource's Trash tab, and the purge
 * `EmptyRecordTrash` and `PruneRecordTrash` share (`purge()`).
 */
class ForceDeleteRecord
{
    public function __construct(private readonly ResourcePaths $paths) {}

    /**
     * As a list's handler: deletes for good the record, or each of the selected records, and says what it did. A
     * selected record the user may not delete or that is in use is kept and counted.
     *
     * @param  Model|Collection<int, Model>  $records
     *
     * @throws AuthorizationException when the list is not a resource's, or the user may not delete the one record
     * @throws ProtectedActionException when the one record is in use or not in the trash, or none of the selected records could be deleted
     */
    public function __invoke(Model|Collection $records, HataUser $actor, ListContext $context): string
    {
        $resource = $context->resource ?? throw new AuthorizationException;

        if ($records instanceof Model) {
            $title = $resource->getRecordTitle($records);
            $this->handle($actor, $resource, $records);

            return (string) __('hata::resources.trash.deleted', ['title' => $title]);
        }

        $deleted = 0;
        $refused = 0;

        foreach ($records as $record) {
            try {
                $this->handle($actor, $resource, $record);
                $deleted++;
            } catch (AuthorizationException) {
                $refused++;
            }
        }

        if ($deleted === 0 && $refused > 0) {
            throw new ProtectedActionException(trans_choice('hata::resources.messages.refused_many', $refused));
        }

        $message = trans_choice('hata::resources.trash.deleted_many', $deleted);

        return $refused === 0 ? $message : $message.' '.trans_choice('hata::resources.messages.refused_many', $refused);
    }

    /**
     * @throws AuthorizationException when the resource has no trash, the record is not its model, or the user may not delete it
     * @throws ProtectedActionException when the record is not in the trash, the resource's `deletionDenial()` gives a
     *                                  reason, or other records still refer to it
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->trashes() || ! $record instanceof ($resource::getModel()) || ! $resource->allows('delete', $actor, $record)) {
            throw new AuthorizationException;
        }

        if (! RecordTrash::isTrashed($record)) {
            throw ProtectedActionException::because('hata::resources.trash.not_trashed');
        }

        $denial = $resource->deletionDenial($record, $actor);

        if ($denial !== null) {
            throw new ProtectedActionException($denial);
        }

        try {
            RecordTransaction::run($record, function () use ($record): void {
                MediaUsage::query()
                    ->where('usable_type', $record->getMorphClass())
                    ->where('usable_id', $record->getKey())
                    ->delete();

                // The `SoftDeletes` model's own `forceDelete()`, with its events.
                $record->forceDelete();
            });
        } catch (QueryException $exception) {
            if (! self::refusedByForeignKey($exception)) {
                throw $exception;
            }

            throw ProtectedActionException::because('hata::resources.messages.in_use', ['title' => $resource->getRecordTitle($record)]);
        }
    }

    /**
     * Deletes for good the rows of these keys that are still in the trash, with their media usages, without
     * authorization, without the resource's `deletionDenial()` and without model events (for `EmptyRecordTrash` and `PruneRecordTrash`): one transaction for
     * them all, three queries (more for a resource with public pages: the children the database would orphan leave
     * for the base and the redirects to the rows go first, `ResourcePaths::purging()`, as the model event would do).
     * When a foreign key refuses the batch, each row is tried in its own transaction and the ones still referred to
     * stay in the trash. With `$trashedBefore` (the prune's cutoff) a row is deleted only
     * while it was trashed before then, checked again under the lock: one restored and trashed again since it was
     * selected keeps its new days in the trash.
     *
     * @param  list<int|string>  $keys  The rows' keys, integers as every resource's (`Resources::register()`); read as
     *                                  integers under the lock.
     * @return int How many rows were deleted.
     */
    public function purge(Model $model, array $keys, ?CarbonInterface $trashedBefore = null): int
    {
        if ($keys === []) {
            return 0;
        }

        try {
            return RecordTransaction::run($model, fn (): int => $this->purgeRows($model, $keys, $trashedBefore));
        } catch (QueryException $exception) {
            if (! self::refusedByForeignKey($exception)) {
                throw $exception;
            }
        }

        $removed = 0;

        foreach ($keys as $key) {
            try {
                $removed += RecordTransaction::run($model, fn (): int => $this->purgeRows($model, [$key], $trashedBefore));
            } catch (QueryException $exception) {
                if (! self::refusedByForeignKey($exception)) {
                    throw $exception;
                }
            }
        }

        return $removed;
    }

    /**
     * @param  list<int|string>  $keys
     */
    private function purgeRows(Model $model, array $keys, ?CarbonInterface $trashedBefore): int
    {
        // Locked first, and only rows still in the trash (and still past the cutoff): one another request restored
        // meanwhile stays, with its usages. A resource's keys are integers (`Resources::register()`).
        $trashed = array_values(array_map(intval(...), $model->newQueryWithoutScopes()
            ->whereKey($keys)
            ->whereNotNull(RecordTrash::column($model))
            ->when($trashedBefore !== null, fn ($query) => $query->where(RecordTrash::column($model), '<', $trashedBefore))
            ->lockForUpdate()
            ->pluck($model->getQualifiedKeyName())
            ->all()));

        if ($trashed === []) {
            return 0;
        }

        $this->paths->purging($model, $trashed);

        MediaUsage::query()
            ->where('usable_type', $model->getMorphClass())
            ->whereIn('usable_id', $trashed)
            ->delete();

        return $model->newQueryWithoutScopes()->whereKey($trashed)->toBase()->delete();
    }

    /**
     * SQLSTATE class 23 is an integrity constraint; on a delete, a foreign key that still points at the row.
     */
    private static function refusedByForeignKey(QueryException $exception): bool
    {
        return str_starts_with((string) $exception->getCode(), '23');
    }
}
