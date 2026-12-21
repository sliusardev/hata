<?php

namespace Hata\Actions\Concerns;

use Hata\Actions\Action;
use Hata\Resources\RelationManagers\RelationManager;
use Illuminate\Contracts\View\View;

/**
 * A relation manager's dialog as a slide-over (`slideOver()`): its create, edit, attach and associate. The slide-over
 * draws the manager's own form (`modalContent()`: the related resource's form or the manager's `form()` at `data`, a
 * many-to-many's `pivotForm()` at `pivot` under it, or the record to link), filled when the action mounts
 * (`mountUsing()`) and saved by the manager on Submit as before (`SaveRecord`, the pivot in one transaction): an error
 * keeps the slide-over open on the field it names.
 *
 * @mixin Action
 */
trait OpensRelationDialog
{
    /**
     * Whether it is the manager's dialog (`relationDialog()`): the manager reads its form only for such an action, never
     * for a site's own of the same name.
     */
    protected bool $opensRelationDialog = false;

    /**
     * Opens the manager's dialog instead of a link or a form of its own.
     *
     * @internal a relation manager's built-in actions (`AutomaticActions`)
     */
    public function relationDialog(): static
    {
        $this->opensRelationDialog = true;

        return $this->url(null)
            ->slideOver()
            ->modalWidth('lg')
            ->modalHeading(static fn (RelationManager $livewire): string => $livewire->dialogHeading())
            ->modalDescription(static fn (RelationManager $livewire): ?string => $livewire->dialogDescription())
            ->modalContent(static fn (): View => view('hata::partials.admin.relations.dialog'))
            ->modalSubmitActionLabel(static fn (RelationManager $livewire): string => $livewire->dialogSubmitLabel())
            ->mountUsing(static fn (RelationManager $livewire) => $livewire->openDialog())
            ->action(static fn (RelationManager $livewire, Action $action): string => $livewire->saveDialog($action));
    }

    /**
     * @internal the relation manager's dialog
     */
    public function opensRelationDialog(): bool
    {
        return $this->opensRelationDialog;
    }
}
