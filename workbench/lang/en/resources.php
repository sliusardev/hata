<?php

return [
    'makers' => [
        'label' => 'Maker',
        'plural' => 'Makers',
        'fields' => [
            'name' => 'Name',
            'country' => 'Country',
            'machines' => 'Machines',
        ],
    ],

    'machines' => [
        'label' => 'Machine',
        'plural' => 'Machines',
        'fields' => [
            'name' => 'Name',
            'maker' => 'Maker',
            'featured' => 'Featured',
            'updated_at' => 'Updated',
        ],
    ],
];
