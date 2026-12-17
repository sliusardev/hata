<?php

namespace Tests\Fixtures\Resources\RelationManagers;

use Hata\Forms\Components\TextInput;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Tables\Columns\TextColumn;

/**
 * A machine's documents (`Machine::documents()`, a `morphMany`) without a resource: the manager's own table and form.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(): array
    {
        return [TextColumn::make('title')];
    }

    public function form(): array
    {
        return [TextInput::make('title')->required()];
    }
}
