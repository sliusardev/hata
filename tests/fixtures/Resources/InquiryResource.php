<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it.
 */
class InquiryResource extends Resource
{
    public static string $model = Inquiry::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Select::make('product_id')->relationship('product', 'name'),
            Textarea::make('message'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name'),
            TextColumn::make('product.name'),
        ];
    }
}
