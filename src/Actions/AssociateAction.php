<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\OpensRelationDialog;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;

/**
 * Associate (Filament's `AssociateAction`, `associate`): a has-many relation manager's header button that opens a
 * slide-over to choose a record of another parent (or none) and moves it to this one. Off until the manager's
 * `getHeaderActions()` turns it on (`'associate' => true`). For a user who may edit the parent.
 */
class AssociateAction extends Action
{
    use OpensRelationDialog;

    public static function getDefaultName(): ?string
    {
        return 'associate';
    }

    protected function setUp(): void
    {
        $this->icon('link')
            ->button()
            ->relationDialog()
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user));
    }
}
