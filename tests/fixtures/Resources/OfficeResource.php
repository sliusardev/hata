<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\TextInput;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;

/**
 * A read-only resource over data that is not in the site's database (`Office`).
 */
class OfficeResource extends Resource
{
    public static string $model = Office::class;

    /**
     * A test's own line over the form; false leaves Hata's, null removes it.
     */
    public static string|false|null $notice = false;

    /**
     * A test's header actions of the record page.
     *
     * @var array<array-key, mixed>
     */
    public static array $headerActions = [];

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? self::$headerActions : [];
    }

    public function getReadOnlyNotice(): ?string
    {
        return self::$notice === false ? parent::getReadOnlyNotice() : self::$notice;
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function form(): array
    {
        return [
            TextInput::make('city'),
            TextInput::make('address'),
            TextInput::make('phone'),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('city')->sortable(),
            TextColumn::make('address'),
            TextColumn::make('phone'),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('city')->options(['Kyiv' => 'Kyiv', 'Lviv' => 'Lviv', 'Odesa' => 'Odesa'])];
    }
}
