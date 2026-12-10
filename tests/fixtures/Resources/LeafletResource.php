<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it (with its table).
 */
class LeafletResource extends Resource
{
    public static string $model = Leaflet::class;

    public function form(): array
    {
        return [
            TextInput::make('title')->required(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('title'),
        ];
    }
}
