<?php

return [
    'makers' => [
        'label' => 'Виробник',
        'plural' => 'Виробники',
        'fields' => [
            'name' => 'Назва',
            'country' => 'Країна',
            'machines' => 'Машини',
        ],
    ],

    'machines' => [
        'label' => 'Машина',
        'plural' => 'Машини',
        'fields' => [
            'name' => 'Назва',
            'maker' => 'Виробник',
            'featured' => 'Рекомендована',
            'updated_at' => 'Оновлено',
        ],
    ],
];
