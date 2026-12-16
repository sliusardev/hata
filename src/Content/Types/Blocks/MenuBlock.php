<?php

namespace Hata\Content\Types\Blocks;

use Hata\Content\BlockType;
use Hata\Forms\Components\MenuItems;

/**
 * A menu: a tree of items, each a label and a link, written per language. Three levels deep unless a subclass listed in
 * `hata.content.types` in its place gives `maxDepth()` another depth.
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
            MenuItems::make('items')->label('hata::blocks.fields.items')->maxDepth($this->maxDepth()),
        ];
    }

    /**
     * The deepest level a menu's item may sit at (1 is the top, a flat list).
     */
    protected function maxDepth(): int
    {
        return MenuItems::DEFAULT_MAX_DEPTH;
    }
}
