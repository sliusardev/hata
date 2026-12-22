<?php

namespace Tests\Fixtures\Resources;

/**
 * The machines with an exporter, under a key of their own.
 */
class ExportedMachineResource extends MachineResource
{
    protected static ?string $exporter = MachineExporter::class;

    public function key(): string
    {
        return 'export-machines';
    }
}
