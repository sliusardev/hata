<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * The parts of the fixture machines: a plain related resource (no translations, publishing or address), so a
 * manager of `Machine::parts()` edits its records in a dialog. Its form chooses the machine, which a manager ties.
 * Its lifecycle hooks are noted (`RecordsLifecycleHooks`).
 */
class PartResource extends Resource
{
    use RecordsLifecycleHooks;

    public static string $model = Part::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('sku')->unique(),
            Select::make('machine_id')->relationship('machine', 'name'),
        ];
    }

    public function table(): array
    {
        return [TextColumn::make('name')->sortable(), TextColumn::make('sku'), TextColumn::make('machine.name')];
    }
}
