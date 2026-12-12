<?php

namespace Hata\Actions\Resources;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The language card's "Unlink" for a translatable resource: takes a record out of its translations, as content's
 * `UnlinkTranslation` does.
 */
class UnlinkTranslation
{
    /**
     * Gives the record a group of its own (a new ULID); it keeps its shared values, which are its own columns, and
     * the others stay together. Unlinking is not an edit: `updated_at` stays.
     *
     * @throws AuthorizationException when the user may not edit the record
     * @throws ProtectedActionException when the record is in the trash (`trashed`) or alone in its group, a trashed
     *                                  translation counted (`alone`)
     */
    public function handle(HataUser $actor, Resource $resource, Model $record): void
    {
        if (! $resource->allows('edit', $actor, $record)) {
            throw new AuthorizationException;
        }

        if (! $resource->isTranslatable() || ! $record instanceof ($resource::getModel()) || ! $record->exists) {
            throw ProtectedActionException::because('hata::resources.translations.cannot_link');
        }

        if (method_exists($record, 'trashed') && $record->trashed()) {
            throw ProtectedActionException::because('hata::resources.translations.trashed');
        }

        $group = (string) Str::ulid();

        RecordTransaction::run($record, function () use ($record, $group): void {
            $others = $record->newQueryWithoutScopes()
                ->where('translation_group', $record->getAttribute('translation_group'))
                ->whereKeyNot($record->getKey())
                ->lockForUpdate()
                ->first([$record->getKeyName()]);

            if ($others === null) {
                throw ProtectedActionException::because('hata::resources.translations.alone');
            }

            // Not through the model: unlinking is not an edit, so `updated_at` stays.
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->update(['translation_group' => $group]);
        });

        $record->setAttribute('translation_group', $group);
        $record->syncOriginalAttribute('translation_group');
        $record->unsetRelation('groupRecords');
    }
}
