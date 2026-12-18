<?php

namespace Hata\Actions;

use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Collection;

/**
 * Dissociate the selected records (Filament's `DissociateBulkAction`, `dissociate`): asks first, then empties their
 * link to the parent in one transaction (all or none). Off until the manager's `bulkActions()` turns it on. For a user
 * who may edit the parent. Not in a trash.
 */
class DissociateBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'dissociate';
    }

    protected function setUp(): void
    {
        $this->icon('link-slash')
            ->requiresConfirmation()
            ->modalDescription(static fn (?Collection $records): string => trans_choice('hata::common.bulk.confirm', $records?->count() ?? 0))
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user))
            ->action(static fn (Collection $records, RelationManager $livewire): string => $livewire->dissociateRecords($records));
    }
}
