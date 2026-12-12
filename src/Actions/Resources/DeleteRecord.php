<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Deletes one record of a resource (refused with the resource's `deletionDenial()` when it gives one): the resource's
 * `deleting()` hook, the record's media usages and the row, in one
 * transaction. A row other rows still point at (a foreign key refuses the delete) is kept, and the refusal says the
 * record is in use. On a resource with a trash (a `SoftDeletes` model, `Resource::trashes()`) it moves the record to
 * the trash instead: the hook runs, the media usages and the record's translations stay (`ForceDeleteRecord` and
 * `PruneRecordTrash` delete it for good later). Also the handler of Hata's own row and bulk Delete on every
 * resource's list (`resources.*`).
 */
class DeleteRecord
{
    /**
     * As a list's handler: deletes the record, or each of the selected records, of the list's resource, and says
     * what it did. A bulk delete goes through every selected record: one the user may not delete or that is in use
     * is kept and counted, and the message names both counts ("N deleted, M kept").
     *
     * @param  Model|Collection<int, Model>  $records
     *
     * @throws AuthorizationException when the list is not a resource's, or the user may not delete the one record (none on a read-only one)
     * @throws ProtectedActionException when the one record is in use, or none of the selected records could be deleted
     */
    public function __invoke(Model|Collection $records, HataUser $actor, ListContext $context): string
    {
        $resource = $context->resource ?? throw new AuthorizationException;

        if ($records instanceof Model) {
            $title = $resource->getRecordTitle($records);
            $this->handle($actor, $resource, $records);

            return (string) __($resource->trashes() ? 'hata::resources.messages.trashed' : 'hata::resources.messages.deleted', ['title' => $title]);
        }

        $deleted = 0;
        $refused = 0;

        foreach ($records as $record) {
            try {
                $this->handle($actor, $resource, $record);
                $deleted++;
            } catch (AuthorizationException) {
                // Refused or in use: `ProtectedActionException` is an `AuthorizationException` too.
                $refused++;
            }
        }

        if ($deleted === 0 && $refused > 0) {
            throw new ProtectedActionException(trans_choice('hata::resources.messages.refused_many', $refused));
        }

        $message = trans_choice($resource->trashes() ? 'hata::resources.messages.trashed_many' : 'hata::resources.messages.deleted_many', $deleted);

        return $refused === 0 ? $message : $message.' '.trans_choice('hata::resources.messages.refused_many', $refused);
    }

    /**
     * @throws AuthorizationException when the user may not delete the record, or the resource is read-only
     * @throws ProtectedActionException with the resource's `deletionDenial()`, or when other records still refer to it
     *                                  (a resource without a trash)
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->allows('delete', $actor, $record)) {
            throw new AuthorizationException;
        }

        $denial = $resource->deletionDenial($record, $actor);

        if ($denial !== null) {
            throw new ProtectedActionException($denial);
        }

        if ($resource->trashes()) {
            // Already in the trash (another tab, another user): nothing to do.
            if (RecordTrash::isTrashed($record)) {
                return;
            }

            RecordTransaction::run($record, function () use ($resource, $record): void {
                $resource->deleting($record);
                $record->delete();
            });

            return;
        }

        try {
            RecordTransaction::run($record, function () use ($resource, $record): void {
                $resource->deleting($record);

                MediaUsage::query()
                    ->where('usable_type', $record->getMorphClass())
                    ->where('usable_id', $record->getKey())
                    ->delete();

                $record->delete();
            });
        } catch (QueryException $exception) {
            // SQLSTATE class 23 is an integrity constraint; on a delete, a foreign key that still points at the row.
            if (! str_starts_with((string) $exception->getCode(), '23')) {
                throw $exception;
            }

            throw ProtectedActionException::because('hata::resources.messages.in_use', ['title' => $resource->getRecordTitle($record)]);
        }
    }
}
