<?php

namespace Hata\Content\Types\Blocks;

use Hata\Content\BlockType;
use Hata\Forms\Components\MenuItems;

/**
 * A menu: a tree of items, each a label and a link, written per language. As deep as `hata.content.menu_depth` (3 by
 * default), or as a subclass listed in `hata.content.types` in its place says in `maxDepth()`.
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
     * The deepest level a menu's item may sit at (1 is the top, a flat list): `hata.content.menu_depth`, read when the
     * field is made; a value below 1 is refused by the field.
     */
    protected function maxDepth(): int
    {
        $depth = config('hata.content.menu_depth');

        return is_numeric($depth) ? (int) $depth : MenuItems::DEFAULT_MAX_DEPTH;
    }
}
