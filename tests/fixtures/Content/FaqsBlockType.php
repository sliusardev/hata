<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;

/**
 * Test-only block type with a repeater: rows of a required question and a rich text answer.
 */
class FaqsBlockType extends BlockType
{
    public function key(): string
    {
        return 'faqs';
    }

    public function modelLabel(): string
    {
        return 'FAQ';
    }

    public function pluralModelLabel(): string
    {
        return 'FAQs';
    }

    public function navigationIcon(): string
    {
        return 'photo';
    }

    public function fields(): array
    {
        return [
            Repeater::make('rows')->schema([
                TextInput::make('question')->required(),
                RichEditor::make('text')->toolbarButtons(['bold', 'attachFiles']),
            ])->cloneable(),
        ];
    }
}
