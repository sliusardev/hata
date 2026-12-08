<?php

namespace Tests\Fixtures\Resources;

use Hata\Fields\Text;
use Hata\Resources\Resource;
use Hata\Resources\Tables\Column;

/**
 * A module's resource over the machines, added by `ModuleResourcesProvider` in its `boot()`.
 */
class ModuleMachineResource extends Resource
{
    public static string $model = Machine::class;

    public function key(): string
    {
        return 'module-machines';
    }

    public function form(): array
    {
        return [Text::make('name')->required()];
    }

    public function table(): array
    {
        return [Column::make('name')];
    }
}
