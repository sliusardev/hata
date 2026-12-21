<?php

namespace Hata\Actions;

use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * View (Filament's `ViewAction`, `view`): a link to the record's page opened read-only, for a user who may view the
 * record but not edit it (a stronger user, the super-admin role). Not on a read-only resource (its Edit reads "View"),
 * not in a trash.
 */
class ViewAction extends EditAction
{
    public static function getDefaultName(): ?string
    {
        return 'view';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(null)
            ->icon('eye')
            ->guard(function (Model $record, HataUser $user, ?ListContext $context): bool {
                $owner = $this->editPageOf($context, $record);
                $listed = $owner !== null && $owner === ($context->resource ?? $this->resource);

                return $owner !== null && ! ($listed && $owner->readOnly())
                    && $owner->allows('view', $user, $record)
                    && ! $owner->allows('edit', $user, $record);
            });
    }
}
