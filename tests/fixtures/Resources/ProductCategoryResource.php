<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it.
 */
class ProductCategoryResource extends Resource
{
    public static string $model = ProductCategory::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('parent_id')->relationship('parent', 'name'),
            TextInput::make('position')->numeric()->shared(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
            TextColumn::make('position')->sortable(),
        ];
    }
}
