<?php

return [

    'greeting' => 'Welcome, :name! Here is what is happening on the site.',
    'filters' => 'Dashboard filters',

    'empty' => [
        'heading' => 'Nothing to show yet',
        'text' => 'Modules add their widgets to this page; none is available to you right now.',
    ],
    'widgets' => [
        'empty' => 'No records yet',
        'content' => [
            'title' => 'Content',
            'published_count' => ':count published',
            'drafts_count' => ':count draft|:count drafts',
            'terms' => 'Always published',
        ],
        'recent_changes' => [
            'title' => 'Recent changes',
            'columns' => [
                'title' => 'Title',
                'type' => 'Type',
                'locale' => 'Language',
                'status' => 'Status',
                'updated_at' => 'Edited',
            ],
            'empty' => [
                'heading' => 'Nothing edited yet',
                'description' => 'The records you and your team edit appear here.',
            ],
            'draft' => 'Draft',
            'published' => 'Published',
        ],
    ],
    'chart_filter' => 'Chart filter',
    'widget_failed' => 'This widget could not be loaded.',
    'notice_dismiss' => 'Dismiss',

];
