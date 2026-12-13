<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Resources\RecordTrash;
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
 * trash). Also the handler of Hata's row and bulk `restore` in a resource's Trash tab.
 */
class RestoreRecord
{
    /**
     * As a list's handler: restores the record, or each of the selected records, and says what it did. A selected
     * record the user may not edit, or whose language is taken, is kept and counted.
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

        foreach ($records as $record) {
            try {
                $this->handle($actor, $resource, $record);
                $restored++;
            } catch (AuthorizationException) {
                $refused++;
            }
        }

        if ($restored === 0 && $refused > 0) {
            throw new ProtectedActionException(trans_choice('hata::resources.trash.restore_refused_many', $refused));
        }

        $message = trans_choice('hata::resources.trash.restored_many', $restored);

        return $refused === 0 ? $message : $message.' '.trans_choice('hata::resources.trash.restore_refused_many', $refused);
    }

    /**
     * @throws AuthorizationException when the resource has no trash, the record is not its model, or the user may not edit it
     * @throws ProtectedActionException when a live record of the group holds the record's language
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->trashes() || ! $record instanceof ($resource::getModel()) || ! $resource->allows('edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        if (! RecordTrash::isTrashed($record)) {
            return;
        }

        RecordTransaction::run($record, function () use ($resource, $record): void {
            if ($resource->isTranslatable() && $this->languageTaken($record)) {
                throw ProtectedActionException::because('hata::resources.trash.restore_taken');
            }

            // `trashed()` above is the `SoftDeletes` trait's, which has `restore()`.
            if (method_exists($record, 'restore')) {
                $record->restore();
            }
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
