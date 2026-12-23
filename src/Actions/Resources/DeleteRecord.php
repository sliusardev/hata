<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\SharedRows;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Deletes one record of a resource (refused with the resource's `deletionDenial()` when it gives one): the resource's
 * `beforeDelete()` hook, the record's media usages, the row and its `afterDelete()`, in one transaction, then its
 * `afterCommit()` once that committed. A row other rows still point at (a foreign key refuses the delete) is kept, and the refusal says the
 * record is in use. On a resource with a trash (a `SoftDeletes` model, `Resource::trashes()`) it moves the record to
 * the trash instead: the hook runs, the media usages and the record's translations stay (`ForceDeleteRecord` and
 * `PruneRecordTrash` delete it for good later). On a tree resource (`Resource::treeRelation()`) the live records below
 * it go to the trash with it, at the same instant (`RecordTree::descendantKeys()`, one update whatever their number),
 * so `RestoreRecord` can tell what went together. Also the handler of Hata's own row and bulk Delete on every
 * resource's list (`resources.*`) and content type's (`content.*`).
 */
class DeleteRecord
{
    /**
     * As a list's handler: deletes the record, or each of the selected records, of the list's resource, and says
     * what it did. A bulk delete goes through every selected record: one the user may not delete or that is in use
     * is kept and counted, and the message names both counts ("N deleted, M kept"). On a group's list each record is
     * deleted through its member (`recordResource()`), and the refusal is worded by the group (`refusedMessage()`).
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
            $below = count($this->handle($actor, $resource, $records));

            if ($below > 0) {
                return trans_choice('hata::resources.messages.trashed_with_descendants', $below, ['title' => $title]);
            }

            return (string) __($resource->trashes() ? 'hata::resources.messages.trashed' : 'hata::resources.messages.deleted', ['title' => $title]);
        }

        $deleted = 0;
        $refused = 0;
        $tree = $resource->trashes() ? RecordTree::for($resource) : null;
        $gone = [];

        // a tree's parents first: a record that went to the trash with its parent is counted, not trashed again
        foreach ($tree !== null ? $records->sortBy(fn (Model $record): int => substr_count((string) $record->getAttribute('path'), '/')) : $records as $record) {
            if (isset($gone[$record->getKey()])) {
                $deleted++;

                continue;
            }

            try {
                foreach ($this->handle($actor, $resource, $record) as $key) {
                    $gone[$key] = true;
                }

                $deleted++;
            } catch (AuthorizationException) {
                // Refused or in use: `ProtectedActionException` is an `AuthorizationException` too.
                $refused++;
            }
        }

        if ($deleted === 0 && $refused > 0) {
            throw new ProtectedActionException(ResourceGroup::refusal($resource, 'hata::resources.messages.refused_many', $refused));
        }

        $message = trans_choice($resource->trashes() ? 'hata::resources.messages.trashed_many' : 'hata::resources.messages.deleted_many', $deleted);

        return $refused === 0 ? $message : $message.' '.ResourceGroup::refusal($resource, 'hata::resources.messages.refused_many', $refused);
    }

    /**
     * Why the record may not be deleted, for the delete dialogs: the resource's `deletionDenial()`, else, on a tree
     * with a trash, its `subtreeDenial()` of the live records below it (one query for their keys).
     */
    public function denial(HataUser $actor, Resource $resource, Model $record): ?string
    {
        $resource = $resource->recordResource($record);
        $denial = $resource->deletionDenial($record, $actor);

        if ($denial !== null || ! $resource->trashes() || RecordTrash::isTrashed($record)) {
            return $denial;
        }

        $keys = RecordTree::for($resource)?->descendantKeys($record) ?? [];

        return $keys === [] ? null : $resource->subtreeDenial($keys, $actor);
    }

    /**
     * @return list<int|string> the keys of the records below it that went to the trash with it (a tree resource's)
     *
     * @throws AuthorizationException when the user may not delete the record, the resource is read-only, or no member of a group owns it
     * @throws ProtectedActionException with the resource's `deletionDenial()` or `subtreeDenial()`, or when other records still refer to it
     *                                  (a resource without a trash)
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): array
    {
        // a group's record is deleted by its member, with the member's rules and hooks
        $resource = $resource->recordResource($record);

        if (! $resource->allows('delete', $actor, $record)) {
            throw new AuthorizationException;
        }

        $denial = $resource->deletionDenial($record, $actor);

        if ($denial !== null) {
            throw new ProtectedActionException($denial);
        }

        return $this->perform($actor, $resource, $record);
    }

    /**
     * The delete itself, once the caller has settled that the user may delete the record: `handle()`, and a user's own
     * account (`DeleteOwnAccount`). The resource's `beforeDelete()` may still refuse.
     *
     * @internal
     *
     * @return list<int|string> as `handle()`
     *
     * @throws ProtectedActionException
     */
    public function perform(HataUser $actor, Resource $resource, Model $record): array
    {
        if ($resource->trashes()) {
            // Already in the trash (another tab, another user): nothing to do.
            if (RecordTrash::isTrashed($record)) {
                return [];
            }

            return RecordTransaction::run($record, function () use ($resource, $record, $actor): array {
                $resource->beforeDelete($record);
                $below = RecordTree::for($resource)?->descendants($record);
                /** @var list<int|string> $keys */
                $keys = $below === null ? [] : $below->pluck($record->getQualifiedKeyName())->all();
                $denial = $keys === [] ? null : $resource->subtreeDenial($keys, $actor);

                if ($denial !== null) {
                    throw new ProtectedActionException($denial);
                }

                $record->delete();

                if ($keys !== []) {
                    // the instant the record was trashed at, as stored, so its subtree shares it
                    $below->getModel()->newQueryWithoutScopes()->whereKey($keys)->whereNull(RecordTrash::column($record))->update([RecordTrash::attribute($record) => RecordTrash::storedAt($record)]);
                }

                $resource->afterDelete($record);

                return $keys;
            }, fn () => $resource->afterCommit($record, 'delete'));
        }

        try {
            RecordTransaction::run($record, function () use ($resource, $record): void {
                SharedRows::lockGroupsOf($resource, [$record->getKey()]);
                $resource->beforeDelete($record);

                $rows = SharedRows::leavingWith($resource, [$record->getKey()]);

                MediaUsage::forgetUsable($record);

                $record->delete();

                if ($rows !== null) {
                    $rows();
                }

                $resource->afterDelete($record);
            }, fn () => $resource->afterCommit($record, 'delete'));

            return [];
        } catch (QueryException $exception) {
            // SQLSTATE class 23 is an integrity constraint; on a delete, a foreign key that still points at the row.
            if (! str_starts_with((string) $exception->getCode(), '23')) {
                throw $exception;
            }

            throw ProtectedActionException::because('hata::resources.messages.in_use', ['title' => $resource->getRecordTitle($record)]);
        }
    }
}
