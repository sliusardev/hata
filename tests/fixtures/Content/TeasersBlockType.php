<?php

namespace Tests\Fixtures\Content;

use Hata\Support\Content\BlockType;
use Hata\Support\Content\Fields\Link;
use Hata\Support\Content\Fields\Repeater;
use Hata\Support\Content\Fields\Text;

/**
 * Test-only block type with links: cards of a title and a link (a repeater's sub-field), and one optional link.
 */
class TeasersBlockType extends BlockType
{
    public function key(): string
    {
        return 'teasers';
    }

    public function label(): string
    {
        return 'Teaser';
    }

    public function pluralLabel(): string
    {
        return 'Teasers';
    }

    public function icon(): string
    {
        return 'link';
    }

    public function fields(): array
    {
        return [
            Repeater::make('cards')->fields([Text::make('title'), Link::make('link')->required()]),
            Link::make('more'),
        ];
    }
}
