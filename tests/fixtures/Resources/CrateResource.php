<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it.
 */
class CrateResource extends Resource
{
    public static string $model = Crate::class;

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Repeater::make('sizes')->relationship()->sharedByTranslations()->orderColumn('position')->schema([
                TextInput::make('label')->required(),
                TextInput::make('price')->required()->numeric(),
                TextInput::make('sku')->unique(),
            ]),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name'),
        ];
    }

    public function allowsTranslationRegrouping(): bool
    {
        return false;
    }
}
