<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ExportsRecords;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Export the ticked records (Filament's `ExportBulkAction`, `export`): `ExportAction` for the selection, in the list's
 * order; the selection stays.
 */
class ExportBulkAction extends BulkAction
{
    use ExportsRecords {
        setUp as private setUpExport;
    }

    protected function setUp(): void
    {
        $this->setUpExport();
        $this->fetchSelectedRecords(false)
            ->deselectRecordsAfterCompletion(false)
            ->action(fn (array $data, HataUser $user, ?ListContext $context, Collection $records): string => $this->export($data, $user, $context, array_values($records->map(fn (Model $record): mixed => $record->getKey())->all())));
    }
}
