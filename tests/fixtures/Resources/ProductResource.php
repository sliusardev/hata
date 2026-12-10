<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it.
 */
class ProductResource extends Resource
{
    public static string $model = Product::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required()->searchable(),
            TextInput::make('slug')->required()->unique(),
            TextInput::make('code')->shared(),
            Select::make('category_id')->relationship('category', 'name'),
            MediaFile::make('photo_id'),
            Textarea::make('summary'),
            Repeater::make('specs')->relationship()->schema([
                TextInput::make('name')->required(),
                TextInput::make('value')->required(),
            ])->orderColumn('position'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('code'),
            TextColumn::make('category.name'),
        ];
    }
}
