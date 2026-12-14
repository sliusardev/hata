<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Forms\Components\Link;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\TextInput;

/**
 * Test-only block type with links: cards of a title and a link (a repeater's sub-field), and one optional link.
 */
class TeasersBlockType extends BlockType
{
    public function key(): string
    {
        return 'teasers';
    }

    public function modelLabel(): string
    {
        return 'Teaser';
    }

    public function pluralModelLabel(): string
    {
        return 'Teasers';
    }

    public function navigationIcon(): string
    {
        return 'link';
    }

    public function fields(): array
    {
        return [
            Repeater::make('cards')->schema([TextInput::make('title'), Link::make('link')->required()]),
            Link::make('more'),
        ];
    }
}
