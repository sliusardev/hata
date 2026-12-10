<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;

/**
 * Not registered by default: the tests register it.
 */
class NoteResource extends Resource
{
    public static string $model = Note::class;

    public function form(): array
    {
        return [
            TextInput::make('title')->required(),
            Textarea::make('body'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('title')->sortable(),
        ];
    }
}
