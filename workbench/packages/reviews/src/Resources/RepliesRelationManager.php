<?php

namespace Acme\Reviews\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\RelationManagers\RelationManager;
use Hata\Tables\Columns\TextColumn;

class RepliesRelationManager extends RelationManager
{
    protected static string $relationship = 'replies';

    public function form(): array
    {
        return [TextInput::make('body')->required()];
    }

    public function table(): array
    {
        return [TextColumn::make('body')];
    }
}
