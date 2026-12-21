<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\PublishRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Publish the selected records (Hata's, `publish`): `PublishRecord` for each, for a user who may edit. Not in a trash.
 */
class PublishBulkAction extends BulkAction
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'publish';
    }

    protected function setUp(): void
    {
        $this->icon('eye')
            ->visible(self::outsideTrash())
            ->guard($this->allowsOnList('edit'))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(PublishRecord::class)($records, $user, $context));
    }
}
