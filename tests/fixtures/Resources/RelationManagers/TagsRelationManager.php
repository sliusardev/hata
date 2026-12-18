<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Resources\RelationManagers\RelationManager;
use Hata\Tables\Columns\TextColumn;

/**
 * A machine's tags (`Machine::tags()`, a `belongsToMany`): no resource of its own, so it declares its table.
 */
class TagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(): array
    {
        return [TextColumn::make('name')->sortable()];
    }
}
