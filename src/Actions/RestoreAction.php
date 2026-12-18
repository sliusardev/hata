<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\RestoreRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Restore (Filament's `RestoreAction`, `restore`): a trashed record back (`RestoreRecord`), for a user who may edit
 * it. In a trash only (one of Hata's trash actions).
 */
class RestoreAction extends Action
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
            ->guard($this->allowsOnRecord('edit'))
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(RestoreRecord::class)($record, $user, $context));
    }
}
