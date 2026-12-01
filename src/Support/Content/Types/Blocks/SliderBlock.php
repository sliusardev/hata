<?php

namespace Hata\Support\Content\Types\Blocks;

use Hata\Support\Content\BlockType;
use Hata\Support\Content\Fields\Link;
use Hata\Support\Content\Fields\MediaFile;
use Hata\Support\Content\Fields\Repeater;
use Hata\Support\Content\Fields\Text;
use Hata\Support\Content\Fields\Textarea;

/**
 * A slider: up to twenty slides of an image, a title, a text and a link, written per language.
 */
class SliderBlock extends BlockType
{
    public const int MAX_SLIDES = 20;

    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'slider';
    }

    public function icon(): string
    {
        return 'photo';
    }

    protected function without(): array
    {
        return [...parent::without(), 'body', 'excerpt', 'author'];
    }

    public function fields(): array
    {
        return [
            Repeater::make('slides')->label('hata::blocks.fields.slides')->fields([
                MediaFile::make('image')->accept('image')->label('hata::blocks.fields.slide_image'),
                Text::make('title')->label('hata::blocks.fields.slide_title'),
                Textarea::make('text')->label('hata::blocks.fields.slide_text'),
                Link::make('link')->label('hata::blocks.fields.slide_link'),
            ])->max(self::MAX_SLIDES),
        ];
    }
}
