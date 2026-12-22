<?php

namespace Hata\Actions;

use Hata\Actions\Concerns\ExportsRecords;
use Hata\Contracts\HataUser;
use Hata\Support\Admin\Lists\ListContext;

/**
 * Export the list (Filament's `ExportAction`, `export`): a file of every row the list shows, with its tab, filters, search
 * and order. Over the list of a resource that names an exporter (`Resource::$exporter`), for users with `<key>.export`.
 */
class ExportAction extends Action
{
    use ExportsRecords {
        setUp as private setUpExport;
    }

    protected function setUp(): void
    {
        $this->setUpExport();
        $this->action(fn (array $data, HataUser $user, ?ListContext $context): string => $this->export($data, $user, $context));
    }
}
