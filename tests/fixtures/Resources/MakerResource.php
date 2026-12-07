<?php

namespace Tests\Fixtures\Resources;

use Hata\Resources\Resource;
use Hata\Support\Content\Fields\Text;

class MakerResource extends Resource
{
    public static string $model = Maker::class;

    public function form(): array
    {
        return [
            Text::make('name')->required(),
            Text::make('country'),
        ];
    }

    public function table(): array
    {
        return [];
    }
}
