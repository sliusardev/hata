<?php

namespace Tests\Fixtures\Resources;

use Hata\Exports\ExportColumn;
use Hata\Exports\Exporter;

class MachineExporter extends Exporter
{
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')->label('Name'),
            ExportColumn::make('maker.name')->label('Maker'),
            ExportColumn::make('power'),
            ExportColumn::make('featured'),
            ExportColumn::make('double')->state(fn (Machine $record): int => 2 * (int) $record->power)->enabledByDefault(false),
            ExportColumn::make('created_at'),
        ];
    }
}
