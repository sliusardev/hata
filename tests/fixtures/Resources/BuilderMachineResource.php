<?php

namespace Tests\Fixtures\Resources;

use Hata\Forms\Components\Builder;
use Hata\Forms\Components\Builder\Block;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\TextInput;

/**
 * Machines whose JSON column `gallery` holds a searchable builder (a hero of an image and a title, a FAQ of rows of a
 * question and an answer): a resource's builder for the public side and the search index. Not registered by default:
 * a test boots with it in place of `MachineResource` (`withBootConfig()`).
 */
class BuilderMachineResource extends MachineResource
{
    public function key(): string
    {
        return 'machines';
    }

    public function form(): array
    {
        return [
            TextInput::make('name')->required(),
            Builder::make('gallery')->blocks([
                Block::make('hero')->schema([MediaFile::make('image')->accept('image'), TextInput::make('title')]),
                Block::make('faq')->schema([
                    TextInput::make('heading'),
                    Repeater::make('items')->schema([TextInput::make('question'), RichEditor::make('answer')]),
                ]),
            ])->searchable(),
        ];
    }
}
