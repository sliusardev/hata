<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\ForceDeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Delete the selected records for good (Filament's `ForceDeleteBulkAction`, `forceDelete`): asks first, then
 * `ForceDeleteRecord` for each, for a user who may delete. In a trash only.
 */
class ForceDeleteBulkAction extends BulkAction
{
    use ActsOnResourceRecords;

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
            ->guard($this->allowsOnList('delete'))
            ->requiresConfirmation()
            ->modalHeading('hata::resources.trash.delete_heading')
            ->modalDescription('hata::resources.trash.delete_many_confirm')
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(ForceDeleteRecord::class)($records, $user, $context));
    }
}
