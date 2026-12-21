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

    /**
     * What `addressPlacement()` answers, for the tests of the form's address.
     *
     * @var 'title'|'aside'|'modal'|'menu'
     */
    public static string $placement = 'title';

    /**
     * What `getTableSelect()` answers, for the tests of the list's address line.
     *
     * @var list<string>|null
     */
    public static ?array $tableSelect = null;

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

    public function addressPlacement(): string
    {
        return static::$placement;
    }

    public function getTableSelect(): ?array
    {
        return static::$tableSelect;
    }

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::base('dealers');
    }
}
