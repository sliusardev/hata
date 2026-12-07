<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Resource;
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
            Text::make('model'),
            Number::make('power'),
            Toggle::make('featured'),
            MediaFile::make('photo_id'),
            Gallery::make('gallery'),
            RichText::make('body'),
            Date::make('released_on'),
        ];
    }

    public function table(): array
    {
        return [];
    }
}
