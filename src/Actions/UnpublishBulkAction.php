<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\UnpublishRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Unpublish the selected records (Hata's, `unpublish`): `UnpublishRecord` for each, for a user who may edit. Not in a trash.
 */
class UnpublishBulkAction extends BulkAction
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'unpublish';
    }

    protected function setUp(): void
    {
        $this->icon('eye-slash')
            ->visible(self::outsideTrash())
            ->guard($this->allowsOnList('edit'))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(UnpublishRecord::class)($records, $user, $context));
    }
}
