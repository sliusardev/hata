<?php

namespace Hata\Actions\Resources;

use Carbon\CarbonInterface;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\MediaUsage;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\ResourcePaths;
use Hata\Support\Resources\SharedRows;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * Deletes for good a record of a resource with a trash (`Resource::trashes()`) that is in the trash: its media usages
 * and the row, in one transaction (the model's own `forceDelete()`, so its events run; the resource's `beforeDelete()`
 * hook ran when it was trashed and does not run again). A row other rows still point at (a foreign key refuses the
 * delete) is kept in the trash, and the refusal says the record is in use; what points at it otherwise follows the
 * site's own foreign keys. A record with public pages first detaches the children the database would orphan (a
 * nullable foreign key with no constraint or `ON DELETE SET NULL`) to the base, through its model's `deleting` event
 * (`HasPublicAddress`, `ResourcePaths::deleting()`); a cascade or a restriction applies as before. Needs
 * `delete`, and is refused with the resource's `deletionDenial()` when it gives one (as `DeleteRecord` is); the
 * purge of `EmptyRecordTrash` and `PruneRecordTrash` bypasses it, as it bypasses the model events. On a tree resource
 * (`Resource::treeRelation()`) the trashed records below it go for good with it (first, without model events, as the
 * purge deletes them): none is left in the trash under a parent that is gone. The resource's `purging()` hook runs
 * inside the transaction before the rows go (content's: the home page setting, the emptied groups), and the rows the
 * translations share go with the group's last record (`SharedRows`). Also the handler
 * of Hata's row and bulk `forceDelete` in a resource's (and a content type's) Trash tab, and the purge
 * `EmptyRecordTrash` and `PruneRecordTrash` share (`purge()`).
 */
class ForceDeleteRecord
{
    public function __construct(private readonly ResourcePaths $paths) {}

    /**
     * As a list's handler: deletes for good the record, or each of the selected records, and says what it did. A
     * selected record the user may not delete or that is in use is kept and counted; on a group's list each goes
     * through its member (`recordResource()`), and the group words the refusal (`refusedMessage()`).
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
        $tree = RecordTree::for($resource);
        $gone = [];

        // a tree's parents first: a record that went with its parent is counted, not deleted again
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
                $refused++;
            }
        }

        if ($deleted === 0 && $refused > 0) {
            throw new ProtectedActionException(ResourceGroup::refusal($resource, 'hata::resources.messages.refused_many', $refused));
        }

        $message = trans_choice('hata::resources.trash.deleted_many', $deleted);

        return $refused === 0 ? $message : $message.' '.ResourceGroup::refusal($resource, 'hata::resources.messages.refused_many', $refused);
    }

    /**
     * @return list<int|string> the keys of the trashed records below it that went for good with it (a tree's)
     *
     * @throws AuthorizationException when the resource has no trash, the record is not its model, the user may not delete it, or no member of a group owns it
     * @throws ProtectedActionException when the record is not in the trash (checked again on its locked row), the resource's `deletionDenial()` gives a
     *                                  reason, or other records still refer to it
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): array
    {
        // a group's record goes through its member, with the member's rules and `purging()` hook
        $resource = $resource->recordResource($record);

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
            return RecordTransaction::run($record, function () use ($resource, $record): array {
                SharedRows::lockGroupsOf($resource, [$record->getKey()]);

                // The row as it is now, locked: one another request restored since it was read is kept.
                $stored = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->first();

                if ($stored === null) {
                    return [];   // deleted for good by another request
                }

                if (! RecordTrash::isTrashed($stored)) {
                    throw ProtectedActionException::because('hata::resources.trash.not_trashed');
                }

                $record->setRawAttributes($stored->getAttributes(), true);
                $below = RecordTree::for($resource)?->descendantKeys($record) ?? [];
                $rows = SharedRows::leavingWith($resource, [$record->getKey(), ...$below]);
                $after = $resource->purging([$record->getKey(), ...$below]);

                if ($below !== []) {
                    $this->purgeRows($record, $below, null);
                }

                MediaUsage::forgetUsable($record);

                // The `SoftDeletes` model's own `forceDelete()`, with its events.
                $record->forceDelete();

                if ($rows !== null) {
                    $rows();
                }

                if ($after !== null) {
                    $after();
                }

                return $below;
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
     * selected keeps its new days in the trash. With the `$resource`, a tree resource's trashed records below the
     * rows go with them (one query more), and the resource's `purging()` hook runs before they go.
     *
     * @param  list<int|string>  $keys  The rows' keys, integers as every resource's (`Resources::register()`); read as
     *                                  integers under the lock.
     * @return int How many rows were deleted.
     */
    public function purge(Model $model, array $keys, ?CarbonInterface $trashedBefore = null, ?Resource $resource = null): int
    {
        if ($keys === []) {
            return 0;
        }

        try {
            return RecordTransaction::run($model, fn (): int => $this->purgeRows($model, $keys, $trashedBefore, $resource));
        } catch (QueryException $exception) {
            if (! self::refusedByForeignKey($exception)) {
                throw $exception;
            }
        }

        $removed = 0;

        foreach ($keys as $key) {
            try {
                $removed += RecordTransaction::run($model, fn (): int => $this->purgeRows($model, [$key], $trashedBefore, $resource));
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
    private function purgeRows(Model $model, array $keys, ?CarbonInterface $trashedBefore, ?Resource $resource = null): int
    {
        if ($resource !== null) {
            SharedRows::lockGroupsOf($resource, $keys);
        }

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

        if ($resource !== null && $resource->treeRelation() !== null) {
            $trashed = [...$trashed, ...$this->trashedBelow($model, $resource, $trashed)];
        }

        $rows = $resource === null ? null : SharedRows::leavingWith($resource, $trashed);
        $after = $resource?->purging($trashed);

        // Only rows still in the trash, read by every statement below itself (no query of its own): the rows and those
        // below them are locked above, so on MySQL and PostgreSQL none can be restored meanwhile; SQLite has no row
        // locks, and there a row another request restored since its selection stays, with its usages, its children and
        // its redirects.
        $column = RecordTrash::column($model);
        $stillTrashed = $model->newQueryWithoutScopes()->whereKey($trashed)->whereNotNull($column);

        $this->paths->purging($model, $stillTrashed);

        MediaUsage::query()
            ->where('usable_type', $model->getMorphClass())
            ->whereIn('usable_id', (clone $stillTrashed)->select($model->getQualifiedKeyName()))
            ->delete();

        $removed = $stillTrashed->toBase()->delete();

        if ($rows !== null) {
            $rows();
        }

        if ($after !== null) {
            $after();
        }

        return $removed;
    }

    /**
     * The keys of the trashed records below the rows of a tree resource, in each row's language (whenever each was
     * trashed), the rows themselves left out: one query for the rows' paths, one for those below them.
     *
     * @param  list<int>  $keys
     * @return list<int>
     */
    private function trashedBelow(Model $model, Resource $resource, array $keys): array
    {
        $translatable = $resource->isTranslatable();
        $rows = $model->newQueryWithoutScopes()->whereKey($keys)->get([$model->getKeyName(), 'path', ...($translatable ? ['locale'] : [])])
            ->filter(fn (Model $row): bool => is_string($row->getAttribute('path')) && $row->getAttribute('path') !== '');

        if ($rows->isEmpty()) {
            return [];
        }

        return array_values(array_map(intval(...), RecordTrash::only($resource->recordQuery())
            ->whereKeyNot($keys)
            ->where(function (Builder $query) use ($rows, $translatable, $model): void {
                foreach ($rows as $row) {
                    $query->orWhere(fn (Builder $below) => $below
                        ->where($model->qualifyColumn('path'), 'like', $row->getAttribute('path').'/%')
                        ->when($translatable, fn (Builder $below) => $below->where($model->qualifyColumn('locale'), $row->getAttribute('locale'))));
                }
            })
            ->lockForUpdate()
            ->pluck($model->getQualifiedKeyName())
            ->all()));
    }

    /**
     * SQLSTATE class 23 is an integrity constraint; on a delete, a foreign key that still points at the row.
     *
     * @internal also a relation manager's writes
     */
    public static function refusedByForeignKey(QueryException $exception): bool
    {
        return str_starts_with((string) $exception->getCode(), '23');
    }
}
