<?php

namespace Hata\Actions;

use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Delete for good (Filament's `ForceDeleteAction`, `forceDelete`): asks first naming the record (and how many below it
 * go along), then `ForceDeleteRecord`, for a user who may delete it. In a trash only.
 */
class ForceDeleteAction extends DeleteAction
{
    public static function getDefaultName(): ?string
    {
        return 'forceDelete';
    }

    protected function setUp(): void
    {
        $this->icon('trash')
            ->color('danger')
            ->visible($this->insideTrash())
            ->belongsToTrash()
            ->guard($this->allowsOnRecord('delete'))
            ->requiresConfirmation()
            ->modalHeading('hata::resources.trash.delete_heading')
            ->modalDescription(function (Model $record, ?ListContext $context): string {
                $text = (string) __('hata::resources.trash.delete_record_confirm', ['title' => (string) $this->getResource($context)?->getRecordTitle($record)]);
                $count = $this->below($record, $context);

                return $count > 0 ? $text.' '.trans_choice('hata::resources.trash.with_descendants', $count) : $text;
            })
            ->action(static fn (Model $record, HataUser $user, ListContext $context): string => app(ForceDeleteRecord::class)($record, $user, $context));
    }
}
