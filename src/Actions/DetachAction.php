<?php

namespace Hata\Actions;

use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Detach (Filament's `DetachAction`, `detach`): asks first, then removes the many-to-many's pivot row; the record
 * itself stays. For a user who may edit the parent. Not in a trash.
 */
class DetachAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'detach';
    }

    protected function setUp(): void
    {
        $this->icon('link-slash')
            ->requiresConfirmation()
            ->modalDescription(static fn (Model $record, RelationManager $livewire): string => (string) __('hata::resources.relations.confirm.detach', ['title' => $livewire->recordTitle($record)]))
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user))
            ->action(static fn (Model $record, RelationManager $livewire): string => $livewire->detachRecords($record));
    }
}
