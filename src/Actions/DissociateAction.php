<?php

namespace Hata\Actions;

use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Dissociate (Filament's `DissociateAction`, `dissociate`): asks first, then empties the has-many record's link to the
 * parent (its foreign key, and morph type); the record stays (refused when the link is required). Off until the
 * manager's `recordActions()` turns it on (`'dissociate' => true`). For a user who may edit the parent. Not in a trash.
 */
class DissociateAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'dissociate';
    }

    protected function setUp(): void
    {
        $this->icon('link-slash')
            ->requiresConfirmation()
            ->modalDescription(static fn (Model $record, RelationManager $livewire): string => (string) __('hata::resources.relations.confirm.dissociate', ['title' => $livewire->recordTitle($record)]))
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user))
            ->action(static fn (Model $record, RelationManager $livewire): string => $livewire->dissociateRecords($record));
    }
}
