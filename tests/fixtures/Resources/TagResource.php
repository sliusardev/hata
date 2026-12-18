<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * The tags of the fixture machines as a resource, for the `belongsToMany` manager tests (registered by them).
 */
class TagResource extends Resource
{
    public static string $model = Tag::class;

    public function form(): array
    {
        return [TextInput::make('name')->required()];
    }

    public function table(): array
    {
        return [TextColumn::make('name')->sortable()];
    }
}
