<?php

namespace Tests\Fixtures\Content;

use Hata\Support\Content\BlockType;
use Hata\Support\Content\Fields\MenuItems;

/**
 * Test-only block type holding a menu: a tree of at most eight items.
 */
class NavigationsBlockType extends BlockType
{
    public function key(): string
    {
        return 'navigations';
    }

    public function label(): string
    {
        return 'Navigation';
    }

    public function pluralLabel(): string
    {
        return 'Navigations';
    }

    public function icon(): string
    {
        return 'bars-3';
    }

    public function fields(): array
    {
        return [MenuItems::make('items')->max(8)];
    }
}
