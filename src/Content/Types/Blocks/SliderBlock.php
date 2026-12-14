<?php

namespace Hata\Content\Types\Blocks;

use Hata\Content\BlockType;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;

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

    public function navigationIcon(): string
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
            Repeater::make('slides')->label('hata::blocks.fields.slides')->schema([
                MediaFile::make('image')->accept('image')->label('hata::blocks.fields.slide_image'),
                TextInput::make('title')->label('hata::blocks.fields.slide_title'),
                Textarea::make('text')->label('hata::blocks.fields.slide_text'),
                Link::make('link')->label('hata::blocks.fields.slide_link'),
            ])->maxItems(self::MAX_SLIDES),
        ];
    }

    /**
     * Without the slides that have nothing to show: a row added and left empty, or one whose file is gone and which
     * has nothing else.
     */
    public function present(array $fields): array
    {
        $fields['slides'] = array_values(array_filter(
            $fields['slides'] ?? [],
            fn (array $slide): bool => ($slide['image'] ?? null) !== null
                || filled($slide['title'] ?? null)
                || filled($slide['text'] ?? null)
                || ($slide['link'] ?? null) !== null,
        ));

        return $fields;
    }
}
