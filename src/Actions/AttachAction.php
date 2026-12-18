<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\OpensRelationDialog;
use Hata\Contracts\HataUser;
use Hata\Resources\RelationManagers\RelationManager;

/**
 * Attach (Filament's `AttachAction`, `attach`): a many-to-many relation manager's header button that opens a slide-over
 * to choose a record not yet attached (searched as the manager's `$recordTitleAttribute`), with the pivot's fields
 * (`pivotForm()`) under it, and attaches it in one transaction. For a user who may edit the parent.
 */
class AttachAction extends Action
{
    use OpensRelationDialog;

    public static function getDefaultName(): ?string
    {
        return 'attach';
    }

    protected function setUp(): void
    {
        $this->icon('link')
            ->button()
            ->relationDialog()
            ->guard(static fn (RelationManager $livewire, HataUser $user): bool => $livewire->mayOnParent('edit', $user));
    }
}
