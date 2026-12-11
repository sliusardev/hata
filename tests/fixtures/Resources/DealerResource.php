<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Flat public pages at `/dealers/<slug>` in every language. Not registered by default: the tests register it.
 */
class DealerResource extends Resource
{
    public static string $model = Dealer::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            TextInput::make('city'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->sortable(),
        ];
    }

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::base('dealers');
    }
}
