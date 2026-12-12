<?php

namespace Tests\Fixtures\Pages;

use Hata\Pages\Page;
use Hata\Tables\Actions\Action;
use Hata\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * A module's base page whose record action calls a private helper of the base (`ToolPage` is the page): the action's
 * closure keeps the base's scope when it runs bound to the live page.
 */
abstract class BaseToolPage extends Page
{
    public ?string $stamped = null;

    public function permission(): ?string
    {
        return null;
    }

    public function table(): array
    {
        return [TextColumn::make('name')];
    }

    public function records(): array
    {
        return ['anvil' => ['name' => 'Anvil']];
    }

    public function recordActions(): array
    {
        return [
            Action::make('stamp')->label('Stamp')->action(function (Model $record): string {
                return $this->stamp($record);
            }),
        ];
    }

    private function stamp(Model $record): string
    {
        $this->stamped = (string) $record->getKey();

        return 'Stamped';
    }
}
