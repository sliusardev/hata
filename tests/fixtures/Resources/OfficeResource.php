<?php

namespace Tests\Fixtures\Resources;

use Hata\Fields\Text;
use Hata\Resources\Resource;
use Hata\Resources\Tables\Column;
use Hata\Resources\Tables\Filter;

/**
 * A read-only resource over data that is not in the site's database (`Office`).
 */
class OfficeResource extends Resource
{
    public static string $model = Office::class;

    public function readOnly(): bool
    {
        return true;
    }

    public function form(): array
    {
        return [
            Text::make('city'),
            Text::make('address'),
            Text::make('phone'),
        ];
    }

    public function table(): array
    {
        return [
            Column::make('city')->sortable(),
            Column::make('address'),
            Column::make('phone'),
        ];
    }

    public function filters(): array
    {
        return [Filter::select('city', ['Kyiv' => 'Kyiv', 'Lviv' => 'Lviv', 'Odesa' => 'Odesa'])];
    }
}
