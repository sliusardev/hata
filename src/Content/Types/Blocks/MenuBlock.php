<?php

namespace Hata\Content\Types\Blocks;

use Hata\Content\BlockType;
use Hata\Forms\Components\MenuItems;

/**
 * A menu: a tree of items, each a label and a link, written per language.
 */
class MenuBlock extends BlockType
{
    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'menu';
    }

    public function navigationIcon(): string
    {
        return 'bars-3';
    }

    protected function without(): array
    {
        return [...parent::without(), 'body', 'excerpt', 'author'];
    }

    public function fields(): array
    {
        return [
            MenuItems::make('items')->label('hata::blocks.fields.items'),
        ];
    }
}
