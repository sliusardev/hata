<?php

namespace Acme\Reviews\Pages;

use Hata\Forms\Components\TextInput;
use Hata\Pages\SettingsPage;

class ReviewsSettingsPage extends SettingsPage
{
    public function translationPrefix(): string
    {
        return 'acme-reviews::';
    }

    public function form(): array
    {
        return [TextInput::make('acme_reviews_per_page')->integer()->required()->rules(['min:1'])];
    }
}
