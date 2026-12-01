<?php

use Hata\Support\Content\Fields\Text;
use Hata\Support\Content\Fields\Textarea;
use Hata\Support\Content\Fields\Toggle;

return [
    'name' => 'Full',
    'description' => 'Every manifest entry.',
    'version' => '1.2.0',
    'author' => 'Studio',
    'screenshot' => 'screenshot.png',
    'class' => 'Themes\Full\Theme',
    'templates' => [
        'landing' => ['label' => 'Landing page', 'types' => ['pages']],
        'wide' => ['label' => 'Wide'],
        'gallery' => ['label' => 'Gallery', 'types' => ['posts']],
    ],
    'positions' => [
        'header' => 'Header',
        'sidebar' => 'Sidebar',
        'footer' => 'Footer',
    ],
    'settings' => [
        Text::make('phone'),
        Textarea::make('footer_text'),
        Toggle::make('show_prices'),
    ],
];
