<?php

return [
    'reviews' => [
        'label' => 'Відгук',
        'plural' => 'Відгуки',
        'fields' => [
            'author' => 'Хто написав',
            'rating' => 'Зірки',
            'approved' => 'Показано на сайті',
        ],
        'actions' => [
            'approve' => 'Схвалити',
        ],
        'relations' => [
            'replies' => [
                'label' => 'Наші відповіді',
                'fields' => [
                    'body' => 'Текст відповіді',
                ],
            ],
        ],
    ],
];
