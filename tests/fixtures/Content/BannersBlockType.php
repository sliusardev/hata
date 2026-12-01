<?php

namespace Tests\Fixtures\Content;

use Hata\Support\Content\BlockType;
use Hata\Support\Content\Fields\Text;

/**
 * Test-only block type: one field of its own, labels given in code.
 */
class BannersBlockType extends BlockType
{
    public function key(): string
    {
        return 'banners';
    }

    public function label(): string
    {
        return 'Banner';
    }

    public function pluralLabel(): string
    {
        return 'Banners';
    }

    public function icon(): string
    {
        return 'megaphone';
    }

    public function fields(): array
    {
        return [Text::make('caption')];
    }
}
