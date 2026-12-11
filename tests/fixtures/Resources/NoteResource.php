<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * Not registered by default: the tests register it. Its record action `pin` (labelled by the site's
 * `hata_resources.notes.actions.pin`) notes the record's key in `$pinned` and names the resource through `$this`.
 */
class NoteResource extends Resource
{
    public static string $model = Note::class;

    /**
     * @var list<int|string>
     */
    public static array $pinned = [];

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

    public function recordActions(): array
    {
        return [
            Action::make('pin')->icon('bookmark')->action(function (Model $record): string {
                static::$pinned[] = $record->getKey();

                return "Pinned in {$this->key()}";
            }),
        ];
    }
}
