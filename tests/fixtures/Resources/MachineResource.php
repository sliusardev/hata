<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Fields\BelongsTo;
use Hata\Resources\Fields\HasMany;
use Hata\Resources\Resource;
use Hata\Resources\Tables\Column;
use Hata\Resources\Tables\Filter;
use Hata\Support\Content\Fields\Date;
use Hata\Support\Content\Fields\Gallery;
use Hata\Support\Content\Fields\MediaFile;
use Hata\Support\Content\Fields\Number;
use Hata\Support\Content\Fields\RichText;
use Hata\Support\Content\Fields\Text;
use Hata\Support\Content\Fields\Toggle;

class MachineResource extends Resource
{
    public static string $model = Machine::class;

    public function form(): array
    {
        return [
            Text::make('name')->required(),
            BelongsTo::make('maker'),
            Text::make('model'),
            Number::make('power'),
            Toggle::make('featured'),
            MediaFile::make('photo_id'),
            Gallery::make('gallery'),
            RichText::make('body'),
            Date::make('released_on'),
            HasMany::make('specs')->fields([
                Text::make('name')->required(),
                Text::make('value')->required(),
                Text::make('unit'),
            ])->orderedBy('position'),
        ];
    }

    public function table(): array
    {
        return [
            Column::make('name')->searchable()->sortable(),
            Column::make('maker.name'),
            Column::make('featured')->boolean(),
            Column::make('updated_at')->date()->sortable()->hideBelow('md'),
        ];
    }

    public function filters(): array
    {
        return [Filter::relation('maker'), Filter::toggle('featured')];
    }
}
