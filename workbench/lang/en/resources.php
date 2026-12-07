<?php

return [
    'makers' => [
        'label' => 'Maker',
        'plural' => 'Makers',
        'fields' => [
            'name' => 'Name',
            'country' => 'Country',
            'parent' => 'Parent maker',
            'machines' => 'Machines',
        ],
    ],

    'machines' => [
        'label' => 'Machine',
        'plural' => 'Machines',
        'fields' => [
            'name' => 'Name',
            'maker' => 'Maker',
            'model' => 'Model',
            'power' => 'Power',
            'featured' => 'Featured',
            'photo_id' => 'Photo',
            'gallery' => 'Gallery',
            'body' => 'Description',
            'released_on' => 'Released on',
            'updated_at' => 'Updated',
            'specs' => 'Specifications',
        ],
        'rows' => [
            'specs' => [
                'name' => 'Name',
                'value' => 'Value',
                'unit' => 'Unit',
            ],
        ],
    ],

    'offices' => [
        'label' => 'Office',
        'plural' => 'Offices',
        'fields' => [
            'city' => 'City',
            'address' => 'Address',
            'phone' => 'Phone',
        ],
    ],
];
