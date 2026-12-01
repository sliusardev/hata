<?php

namespace Hata\Support\Content\Types\Blocks;

use Hata\Support\Content\BlockType;
use Hata\Support\Content\Fields\Text;
use Hata\Support\Content\Fields\Textarea;

/**
 * The contacts of a business: phones, an e-mail and a map link the same in every language, an address and opening
 * hours written per language.
 */
class ContactsBlock extends BlockType
{
    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'contacts';
    }

    public function icon(): string
    {
        return 'phone';
    }

    protected function without(): array
    {
        return [...parent::without(), 'body', 'excerpt', 'author'];
    }

    public function fields(): array
    {
        return [
            Textarea::make('phones')->shared()->label('hata::blocks.fields.phones')->help('hata::blocks.fields.phones_help'),
            Text::make('email')->email()->shared()->label('hata::blocks.fields.email'),
            Textarea::make('address')->label('hata::blocks.fields.address'),
            Textarea::make('hours')->label('hata::blocks.fields.hours'),
            Text::make('map_url')->url()->shared()->label('hata::blocks.fields.map_url')->help('hata::blocks.fields.map_url_help'),
        ];
    }
}
