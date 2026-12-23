<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Hata\Support\Resources\SharedRows;
use Hata\Support\Resources\TranslationGroup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/**
 * The language card's "Unlink" for a translatable resource: takes a record out of its translations, as content's
 * `UnlinkTranslation` does.
 */
class UnlinkTranslation
{
    /**
     * Gives the record a group of its own (the model's `newTranslationGroup()`: a new ULID, or content's new anchor
     * row of the record's type, made inside the transaction once the record is known not to be alone); it keeps its
     * shared values, which are its own columns, and the others stay together. Unlinking is not an edit: `updated_at`
     * stays. The model is told of both groups (`touchTranslationGroup()`).
     *
     * @throws AuthorizationException when the user may not edit the record
     * @throws ProtectedActionException when the resource keeps its groups (`fixed`, `allowsTranslationRegrouping()`), the record is in the trash (`trashed`) or alone in its group, a trashed
     *                                  translation counted (`alone`)
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->allows('edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        // rows the group shares would be lost to the record, though another resource shows them (`SharedRows`)
        if (! $resource->allowsTranslationRegrouping() || SharedRows::of($resource) !== []) {
            throw ProtectedActionException::because('hata::resources.translations.fixed');
        }

        if (! $resource->isTranslatable() || ! $record instanceof ($resource::getModel()) || ! $record->exists) {
            throw ProtectedActionException::because('hata::resources.translations.cannot_link');
        }

        if (method_exists($record, 'trashed') && $record->trashed()) {
            throw ProtectedActionException::because('hata::resources.translations.trashed');
        }

        $column = TranslationGroup::column($record);
        $left = $record->getAttribute($column);

        $group = RecordTransaction::run($record, function () use ($record, $column, $left): mixed {
            // The whole group in key order, the record's own row too, as `SaveRecord` and `LinkTranslation` lock it.
            $rows = $record->newQueryWithoutScopes()
                ->where($column, $left)
                ->orderBy($record->getKeyName())
                ->lockForUpdate()
                ->get([$record->getKeyName()]);

            // alone, or taken out of the group meanwhile
            if ($rows->count() < 2 || ! $rows->contains(fn (Model $row): bool => $row->is($record))) {
                throw ProtectedActionException::because('hata::resources.translations.alone');
            }

            $group = method_exists($record, 'newTranslationGroup') ? $record->newTranslationGroup() : null;

            // Not through the model: unlinking is not an edit, so `updated_at` stays.
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->update([$column => $group]);

            if (method_exists($record, 'touchTranslationGroup')) {
                $record->touchTranslationGroup($left);
            }

            return $group;
        });

        $record->setAttribute($column, $group);
        $record->syncOriginalAttribute($column);
        $record->unsetRelation('groupRecords');
    }
}
