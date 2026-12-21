<?php

namespace Hata\Actions;

/**
 * Empty the trash (Hata's, `emptyTrash`): a resource list's Trash-tab toolbar button that asks first and deletes for
 * good what the tab holds (`EmptyRecordTrash`). Its look and dialog are here; the list gives what depends on its own
 * state (whether the tab holds records, the count, the run), so nothing of it is callable from the browser but
 * through the runner. One of Hata's trash actions.
 */
class EmptyTrashAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'emptyTrash';
    }

    protected function setUp(): void
    {
        $this->icon('trash')
            ->color('danger')
            ->button()
            ->belongsToTrash()
            ->requiresConfirmation()
            ->modalHeading('hata::resources.trash.empty_title')
            ->modalSubmitActionLabel('hata::resources.trash.empty');
    }
}
