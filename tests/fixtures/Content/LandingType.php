<?php

namespace Tests\Fixtures\Content;

use Hata\Content\ContentType;
use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;

/**
 * Test-only type of landing pages (`landings`, at `/landings/<slug>`) whose `content` is the design's builder: a hero
 * (an image, a required title, a text and a button), a text block (rich text with images) and a FAQ (a heading and
 * rows of a question and an answer, with a gallery); collapsed unless `$collapsed` is false.
 */
class LandingType extends ContentType
{
    public static bool $collapsed = true;

    public function key(): string
    {
        return 'landings';
    }

    public function modelLabel(): string
    {
        return 'Landing';
    }

    public function pluralModelLabel(): string
    {
        return 'Landings';
    }

    public function navigationIcon(): string
    {
        return 'rectangle-group';
    }

    public function hierarchical(): bool
    {
        return false;
    }

    public function base(string $locale): ?string
    {
        return 'landings';
    }

    public function fields(): array
    {
        return [
            Builder::make('content')->blocks([
                Block::make('hero')->icon('photo')->schema([
                    MediaFile::make('image')->accept('image'),
                    TextInput::make('title')->required(),
                    Textarea::make('text'),
                    Link::make('button'),
                ]),
                Block::make('text')->icon('document-text')->schema([RichEditor::make('text')->toolbarButtons(['bold', 'attachFiles'])]),
                Block::make('faq')->icon('question-mark-circle')->schema([
                    TextInput::make('heading'),
                    Repeater::make('items')->schema([
                        TextInput::make('question'),
                        RichEditor::make('answer'),
                        Gallery::make('photos'),
                    ])->maxItems(20),
                ]),
            ])->minItems(1)->maxItems(30)->collapsed(self::$collapsed)->cloneable()->searchable(),
        ];
    }
}
