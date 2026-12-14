<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Forms\Components\MenuItems;

/**
 * Test-only block type holding a menu: a tree of at most eight items.
 */
class NavigationsBlockType extends BlockType
{
    public function key(): string
    {
        return 'navigations';
    }

    public function modelLabel(): string
    {
        return 'Navigation';
    }

    public function pluralModelLabel(): string
    {
        return 'Navigations';
    }

    public function navigationIcon(): string
    {
        return 'bars-3';
    }

    public function fields(): array
    {
        return [MenuItems::make('items')->maxItems(8)];
    }
}
