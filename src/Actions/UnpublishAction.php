<?php

namespace Hata\Actions;

use Hata\Actions\Resources\UnpublishRecord;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Unpublish (Hata's, `unpublish`): a published or scheduled record of a publishing resource goes back to a draft
 * (`UnpublishRecord`), for a user who may edit it. Not in a trash.
 */
class UnpublishAction extends PublishAction
{
    public static function getDefaultName(): ?string
    {
        return 'unpublish';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->icon('eye-slash')
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(UnpublishRecord::class)($record, $user, $context));
    }

    protected function offeredFor(?EntryState $state): bool
    {
        return in_array($state, [EntryState::Published, EntryState::Scheduled], true);
    }
}
