<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Fields\BelongsTo;
use Hata\Resources\Fields\HasMany;
use Hata\Resources\Resource;
use Hata\Resources\Tables\Column;
use Hata\Support\Content\Fields\Text;

class MakerResource extends Resource
{
    public static string $model = Maker::class;

    public function form(): array
    {
        return [
            Text::make('name')->required(),
            Text::make('country'),
            BelongsTo::make('parent'),
            HasMany::make('machines')->asList(),
        ];
    }

    public function table(): array
    {
        return [
            Column::make('name')->searchable()->sortable(),
            Column::make('country'),
            Column::count('machines'),
        ];
    }
}
