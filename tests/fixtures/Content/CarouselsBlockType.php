<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;

/**
 * Test-only block type with a repeater: at most three slides of an image, a required title and a text.
 */
class CarouselsBlockType extends BlockType
{
    public function key(): string
    {
        return 'carousels';
    }

    public function label(): string
    {
        return 'Carousel';
    }

    public function pluralLabel(): string
    {
        return 'Carousels';
    }

    public function icon(): string
    {
        return 'photo';
    }

    public function fields(): array
    {
        return [
            Repeater::make('slides')->schema([
                MediaFile::make('image')->accept('image'),
                TextInput::make('title')->required(),
                Textarea::make('text'),
            ])->maxItems(3),
        ];
    }
}
