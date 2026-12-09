<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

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
        return [TextInput::make('name')->required()];
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }
}
