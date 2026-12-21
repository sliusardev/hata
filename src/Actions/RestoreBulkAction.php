<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Restore the selected records (Filament's `RestoreBulkAction`, `restore`): `RestoreRecord` for each (one the user may not edit, or whose language is taken, is kept and counted), for a user who may edit. In a trash only.
 */
class RestoreBulkAction extends BulkAction
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'restore';
    }

    protected function setUp(): void
    {
        $this->icon('arrow-uturn-left')
            ->visible($this->insideTrash())
            ->belongsToTrash()
            ->guard($this->allowsOnList('edit'))
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(RestoreRecord::class)($records, $user, $context));
    }
}
