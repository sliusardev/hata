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

    'products' => [
        'label' => 'Product',
        'plural' => 'Products',
        'fields' => [
            'name' => 'Name',
            'slug' => 'Slug',
            'code' => 'Code',
            'category' => 'Category',
            'photo_id' => 'Photo',
            'summary' => 'Summary',
            'specs' => 'Specifications',
        ],
        'rows' => [
            'specs' => [
                'name' => 'Name',
                'value' => 'Value',
            ],
        ],
    ],

    'product-categories' => [
        'label' => 'Product category',
        'plural' => 'Product categories',
        'fields' => [
            'name' => 'Name',
            'parent' => 'Parent category',
            'position' => 'Position',
        ],
    ],

    'inquiries' => [
        'label' => 'Inquiry',
        'plural' => 'Inquiries',
        'fields' => [
            'name' => 'Name',
            'product' => 'Product',
            'message' => 'Message',
        ],
    ],

    'notes' => [
        'label' => 'Note',
        'plural' => 'Notes',
        'fields' => [
            'title' => 'Title',
            'body' => 'Text',
        ],
        'actions' => [
            'pin' => 'Pin',
        ],
    ],
];
