<?php

namespace Hata\Support\Content\Types\Blocks;

use Hata\Support\Content\BlockType;

/**
 * A block of formatted text (a notice, a footer note): the body and nothing else.
 */
class TextBlock extends BlockType
{
    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'text';
    }

    public function icon(): string
    {
        return 'bars-3-bottom-left';
    }

    protected function without(): array
    {
        return [...parent::without(), 'excerpt', 'author'];
    }
}
