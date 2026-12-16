<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Hata\Resources\ResourceGroup;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
use Hata\Support\Resources\RecordTree;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Takes a record of a resource with a trash (`Resource::trashes()`) out of the trash, as it was, in its group of
 * translations. Needs `edit`. A translatable record whose language a live record of its group now holds is refused
 * (`hata::resources.trash.restore_taken`): the unique index of `$table->translatable()` counts trashed rows, so Hata's
 * own actions never get there, but a site's hand-made columns without that index may. A record with public pages
 * whose path another record took meanwhile gets a numeric suffix on its slug, and the records below it follow, with no
 * redirect (its model's `saving` event, `ResourcePaths`; its old addresses answered nothing while it was in the
 * trash). On a tree resource (`Resource::treeRelation()`) its trashed parents come back first, from the top down (a
 * record is never live under a trashed one), and the records below it that went to the trash with it (at the same
 * instant, `DeleteRecord`) come back with it; one trashed on its own before stays there. Two updates whatever their
 * number; their paths were kept while they were in the trash, so they are free. Also the handler of Hata's row and
 * bulk `restore` in a resource's (and a content type's) Trash tab.
 */
class RestoreRecord
{
    /**
     * As a list's handler: restores the record, or each of the selected records, and says what it did. A selected
     * record the user may not edit, or whose language is taken, is kept and counted; on a group's list each goes
     * through its member (`recordResource()`), and the group words the refusal (`refusedMessage()`).
     *
     * @param  Model|Collection<int, Model>  $records
     *
     * @throws AuthorizationException when the list is not a resource's, or the user may not edit the one record
     * @throws ProtectedActionException when the one record's language is taken, or none of the selected records could be restored
     */
    public function __invoke(Model|Collection $records, HataUser $actor, ListContext $context): string
    {
        $resource = $context->resource ?? throw new AuthorizationException;

        if ($records instanceof Model) {
            $this->handle($actor, $resource, $records);

            return (string) __('hata::resources.trash.restored', ['title' => $resource->getRecordTitle($records)]);
        }

        $restored = 0;
        $refused = 0;
        $back = [];

        $tree = RecordTree::for($resource);

        // a tree's parents first, so each brings back the records trashed with it; a record an earlier one brought
        // back (an ancestor, or one trashed with it) is counted, not restored again
        foreach ($tree !== null ? $records->sortBy(fn (Model $record): int => substr_count((string) $record->getAttribute('path'), '/')) : $records as $record) {
            if (isset($back[$record->getKey()])) {
                $restored++;

                continue;
            }

            try {
                foreach ($this->handle($actor, $resource, $record) as $key) {
                    $back[$key] = true;
                }

                $restored++;
            } catch (AuthorizationException) {
                $refused++;
            }
        }

        if ($restored === 0 && $refused > 0) {
            throw new ProtectedActionException(ResourceGroup::refusal($resource, 'hata::resources.trash.restore_refused_many', $refused));
        }

        $message = trans_choice('hata::resources.trash.restored_many', $restored);

        return $refused === 0 ? $message : $message.' '.ResourceGroup::refusal($resource, 'hata::resources.trash.restore_refused_many', $refused);
    }

    /**
     * @return list<int|string> the keys of the other records it brought back (a tree's trashed ancestors and the
     *                          records trashed with it)
     *
     * @throws AuthorizationException when the resource has no trash, the record is not its model, the user may not edit it, or no member of a group owns it
     * @throws ProtectedActionException when a live record of the group holds the record's language
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): array
    {
        // a group's record is restored by its member, with the member's rules
        $resource = $resource->recordResource($record);

        if (! $resource->trashes() || ! $record instanceof ($resource::getModel()) || ! $resource->allows('edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        if (! RecordTrash::isTrashed($record)) {
            return [];
        }

        return RecordTransaction::run($record, function () use ($resource, $record): array {
            if ($resource->isTranslatable() && $this->languageTaken($record)) {
                throw ProtectedActionException::because('hata::resources.trash.restore_taken');
            }

            $tree = RecordTree::for($resource);
            $column = RecordTrash::attribute($record);
            $together = $tree?->descendants($record)?->where(RecordTrash::column($record), RecordTrash::storedAt($record))->pluck($record->getQualifiedKeyName())->all() ?? [];
            $ancestors = $tree?->trashedAncestorKeys($record) ?? [];

            if ($ancestors !== []) {
                $record->newQueryWithoutScopes()->whereKey($ancestors)->update([$column => null]);
            }

            // `trashed()` above is the `SoftDeletes` trait's, which has `restore()`.
            if (method_exists($record, 'restore')) {
                $record->restore();
            }

            if ($together !== []) {
                $record->newQueryWithoutScopes()->whereKey($together)->update([$column => null]);
            }

            /** @var list<int|string> */
            return [...$ancestors, ...$together];
        });
    }

    /**
     * Whether another live row of the record's group has its language (its rows locked until the restore commits).
     */
    private function languageTaken(Model $record): bool
    {
        return $record->newQueryWithoutScopes()
            ->where($record->qualifyColumn(TranslationGroup::column($record)), $record->getAttribute(TranslationGroup::column($record)))
            ->where($record->qualifyColumn('locale'), $record->getAttribute('locale'))
            ->whereKeyNot($record->getKey())
            ->whereNull(RecordTrash::column($record))
            ->lockForUpdate()
            ->exists();
    }
}
