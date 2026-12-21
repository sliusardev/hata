<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\PublishRecord;
use Hata\Contracts\HataUser;
use Hata\Enums\EntryState;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Publish (Hata's, `publish`): a draft or scheduled record of a publishing resource goes live now (`PublishRecord`),
 * for a user who may edit it. Not in a trash.
 */
class PublishAction extends Action
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'publish';
    }

    protected function setUp(): void
    {
        $this->icon('eye')
            ->visible(self::outsideTrash())
            ->guard(fn (Model $record, HataUser $user, ?ListContext $context): bool => $this->edits($record, $user, $context) && $this->offeredFor(self::stateOf($record)))
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(PublishRecord::class)($record, $user, $context));
    }

    protected function offeredFor(?EntryState $state): bool
    {
        return ! in_array($state, [null, EntryState::Published], true);
    }

    protected function edits(Model $record, HataUser $user, ?ListContext $context): bool
    {
        $owner = self::ownerOf($context, $record, $this->resource);

        return $owner !== null && $owner->publishesInForm() && $owner->allows('edit', $user, $record);
    }
}
