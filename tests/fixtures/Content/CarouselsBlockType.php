<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Fields\MediaFile;
use Hata\Fields\Repeater;
use Hata\Fields\Text;
use Hata\Fields\Textarea;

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
            Repeater::make('slides')->fields([
                MediaFile::make('image')->accept('image'),
                Text::make('title')->required(),
                Textarea::make('text'),
            ])->max(3),
        ];
    }
}
