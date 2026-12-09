<?php

namespace Tests\Fixtures\Content;

use Hata\Content\BlockType;
use Hata\Forms\Components\TextInput;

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
        return [TextInput::make('caption')];
    }
}
