<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ActsOnResourceRecords;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Delete the selected records (Filament's `DeleteBulkAction`, `delete`): asks first, then `DeleteRecord` for each
 * (into the trash on a resource with one; a record the resource refuses is kept and counted), for a user who may
 * delete. Not in a trash.
 */
class DeleteBulkAction extends BulkAction
{
    use ActsOnResourceRecords;

    public static function getDefaultName(): ?string
    {
        return 'delete';
    }

    protected function setUp(): void
    {
        $this->icon('trash')
            ->color('danger')
            ->visible(self::outsideTrash())
            ->guard($this->allowsOnList('delete'))
            ->requiresConfirmation()
            ->modalHeading(fn (?Collection $records, ?ListContext $context): string => $this->trashes($context) ? trans_choice('hata::resources.trash.move_many_heading', $records?->count() ?? 0) : (string) __('hata::actions.delete'))
            ->modalDescription(fn (?Collection $records, ?ListContext $context): string => $this->trashes($context)
                ? trans_choice('hata::resources.trash.move_many_confirm', (int) config('hata.content.trash_days'))
                : trans_choice('hata::common.bulk.confirm', $records?->count() ?? 0))
            ->modalSubmitActionLabel(fn (?ListContext $context): string => $this->trashes($context) ? 'hata::resources.trash.move' : 'hata::actions.delete')
            ->action(static fn (Collection $records, HataUser $user, ListContext $context): string => app(DeleteRecord::class)($records, $user, $context));
    }

    private function trashes(?ListContext $context): bool
    {
        return $this->getResource($context)?->trashes() ?? false;
    }
}
