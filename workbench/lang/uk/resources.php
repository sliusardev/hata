<?php

return [
    'makers' => [
        'label' => 'Виробник',
        'plural' => 'Виробники',
        'fields' => [
            'name' => 'Назва',
            'country' => 'Країна',
            'parent' => 'Головний виробник',
            'machines' => 'Машини',
        ],
    ],

    'machines' => [
        'label' => 'Машина',
        'plural' => 'Машини',
        'fields' => [
            'name' => 'Назва',
            'maker' => 'Виробник',
            'model' => 'Модель',
            'power' => 'Потужність',
            'featured' => 'Рекомендована',
            'photo_id' => 'Фото',
            'gallery' => 'Галерея',
            'body' => 'Опис',
            'released_on' => 'Дата випуску',
            'updated_at' => 'Оновлено',
            'specs' => 'Характеристики',
        ],
        'rows' => [
            'specs' => [
                'name' => 'Назва',
                'value' => 'Значення',
                'unit' => 'Одиниця',
            ],
        ],
    ],

    'offices' => [
        'label' => 'Офіс',
        'plural' => 'Офіси',
        'fields' => [
            'city' => 'Місто',
            'address' => 'Адреса',
            'phone' => 'Телефон',
        ],
    ],
];
