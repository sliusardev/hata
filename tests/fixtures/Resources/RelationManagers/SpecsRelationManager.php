<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;
use Hata\Tables\Columns\TextColumn;

/**
 * A machine's specs (`Machine::specs()`, a `hasMany` without a resource), titled and iconed by the manager.
 */
class SpecsRelationManager extends RelationManager
{
    protected static string $relationship = 'specs';

    protected static ?string $title = 'Specifications';

    protected static ?string $icon = 'list-bullet';

    public function table(): array
    {
        return [TextColumn::make('name')->sortable(), TextColumn::make('value')];
    }
}
