<?php

return [
    'reviews' => [
        'label' => 'Review',
        'plural' => 'Reviews',
        'fields' => [
            'author' => 'Written by',
            'rating' => 'Stars',
            'approved' => 'Shown on the site',
        ],
        'actions' => [
            'approve' => 'Approve it',
        ],
        'relations' => [
            'replies' => [
                'label' => 'Our answers',
                'fields' => [
                    'body' => 'Answer text',
                ],
            ],
        ],
    ],
];
