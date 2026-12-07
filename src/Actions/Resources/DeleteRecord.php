<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\AdminUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Deletes one record of a resource: the resource's `deleting()` hook, the record's media usages and the row, in one
 * transaction. A row other rows still point at (a foreign key refuses the delete) is kept, and the refusal says the
 * record is in use. Also the handler of Hata's own row and bulk Delete on every resource's list (`resources.*`).
 */
class DeleteRecord
{
    /**
     * As a list's handler: deletes the record, or each of the selected records, of the list's resource, and says
     * what it did. A bulk delete keeps the records the user may not delete or that are in use, and counts them.
     *
     * @param  Model|Collection<int, Model>  $records
     *
     * @throws AuthorizationException when the list is not a resource's, or the user may not delete the record (none on a read-only one)
     * @throws ProtectedActionException when nothing could be deleted because it is in use
     */
    public function __invoke(Model|Collection $records, AdminUser $actor, ListContext $context): string
    {
        $resource = $context->resource ?? throw new AuthorizationException;

        if ($records instanceof Model) {
            $title = $resource->recordTitle($records);
            $this->handle($actor, $resource, $records);

            return (string) __('hata::resources.messages.deleted', ['title' => $title]);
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

        $message = trans_choice('hata::resources.messages.deleted_many', $deleted);

        return $refused === 0 ? $message : $message.' '.trans_choice('hata::resources.messages.refused_many', $refused);
    }

    /**
     * @throws AuthorizationException when the user may not delete the record, or the resource is read-only
     * @throws ProtectedActionException when other records still refer to it
     */
    public function handle(AdminUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->allows('delete', $actor, $record)) {
            throw new AuthorizationException;
        }

        try {
            DB::transaction(function () use ($resource, $record): void {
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

            throw ProtectedActionException::because('hata::resources.messages.in_use', ['title' => $resource->recordTitle($record)]);
        }
    }
}
