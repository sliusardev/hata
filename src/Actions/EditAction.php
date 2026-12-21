<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Concerns\OpensRelationDialog;
use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Edit (Filament's `EditAction`, `edit`): a link to the record's edit page, for a user who may view and edit it; on a
 * read-only resource it reads "View" and needs `view` alone. Not in a trash. A relation manager's opens the record in a
 * slide-over (`relationDialog()`), or links to the related resource's edit page in its pages mode.
 */
class EditAction extends Action
{
    use ActsOnResourceRecords;
    use OpensRelationDialog;

    public static function getDefaultName(): ?string
    {
        return 'edit';
    }

    protected function setUp(): void
    {
        $this->label(fn (?ListContext $context): ?string => $this->getResource($context)?->readOnly() ? 'hata::actions.view' : null)
            ->icon(fn (?ListContext $context): string => $this->getResource($context)?->readOnly() ? 'eye' : 'pencil-square')
            ->url(fn (Model $record, ?ListContext $context): string => (string) self::ownerOf($context, $record, $this->resource)?->getUrl('edit', ['record' => $record->getKey()]))
            ->visible(self::outsideTrash())
            ->guard(function (Model $record, HataUser $user, ?ListContext $context): bool {
                $owner = $this->editPageOf($context, $record);
                $listed = $owner !== null && $owner === ($context->resource ?? $this->resource);

                return $owner !== null && $owner->allows('view', $user, $record)
                    && (($listed && $owner->readOnly()) || $owner->allows('edit', $user, $record));
            });
    }

    /**
     * The resource whose edit page opens the record: the list's own, or a group member with an edit page.
     */
    protected function editPageOf(?ListContext $context, Model $record): ?Resource
    {
        $owner = self::ownerOf($context, $record, $this->resource);

        return $owner !== null && ($owner === ($context->resource ?? $this->resource) || $owner->hasPage('edit')) ? $owner : null;
    }
}
