<?php

namespace Hata\Actions;

use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Collection;

/**
 * Detach the selected records (Filament's `DetachBulkAction`, `detach`): asks first, then removes their pivot rows; the
 * records stay. For a user who may edit the parent. Not in a trash.
 */
class DetachBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'detach';
    }

    protected function setUp(): void
    {
        $this->icon('link-slash')
            ->requiresConfirmation()
            ->modalDescription(static fn (?Collection $records): string => trans_choice('hata::common.bulk.confirm', $records?->count() ?? 0))
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user))
            ->action(static fn (Collection $records, RelationManager $livewire): string => $livewire->detachRecords($records));
    }
}
