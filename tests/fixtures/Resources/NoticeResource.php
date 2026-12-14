<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Flat public pages at the root in English and at `/oholoshennia` in Ukrainian: a second table at the root. Not registered
 * by default: the tests register it.
 */
class NoticeResource extends Resource
{
    public static string $model = Notice::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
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
        return PublicAddress::base(['en' => '', 'uk' => 'oholoshennia']);
    }
}
