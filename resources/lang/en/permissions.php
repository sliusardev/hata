<?php

return [

    'groups' => [
        'admin' => 'Admin panel',
        'users' => 'Users',
        'roles' => 'Roles',
        'media' => 'Media library',
        'forms' => 'Forms',
        'form-messages' => 'Form messages',
        'outgoing-messages' => 'Templates',
        'payments' => 'Payments',
        'payment-gateways' => 'Payment gateways',
        'channels' => 'Channels',
        'redirects' => 'Redirects',
        'settings' => 'Site settings',
        'features' => 'Features',
        'security' => 'Site security',
        'maintenance' => 'Maintenance',
        'themes' => 'Themes',
        'home' => 'Home page',
        'pages' => 'Pages',
        'posts' => 'Posts',
        'categories' => 'Categories',
        'tags' => 'Tags',
        'text' => 'Text blocks',
        'contacts' => 'Contacts blocks',
        'slider' => 'Sliders',
        'menu' => 'Menus',
    ],

    'items' => [
        'admin' => [
            'access' => 'Access the admin panel',
        ],
        'users' => [
            'view' => 'View users',
            'create' => 'Create users',
            'edit' => 'Edit users and their roles',
            'delete' => 'Delete users',
            'impersonate' => 'Sign in as a user',
        ],
        'roles' => [
            'view' => 'View roles and their permissions',
            'create' => 'Create roles',
            'edit' => 'Edit roles and their permissions',
            'delete' => 'Delete roles',
        ],
        'media' => [
            'view' => 'View the media library',
            'upload' => 'Upload files',
            'edit' => 'Edit files and folders',
            'delete' => 'Delete files and folders',
        ],
        'forms' => [
            'view' => 'View forms',
            'create' => 'Create forms',
            'edit' => 'Edit forms',
            'delete' => 'Delete forms',
        ],
        'form-messages' => [
            'view' => 'Read messages and get notified about new ones',
            'edit' => 'Mark, archive and annotate messages, send them again',
            'delete' => 'Delete messages',
            'export' => 'Export messages to a file',
        ],
        'outgoing-messages' => [
            'view' => 'View templates',
            'edit' => 'Edit and test templates',
        ],
        'payments' => [
            'view' => 'View payments and get warned about holds that end soon',
            'manage' => 'Create payments, capture, release and refund money',
        ],
        'payment-gateways' => [
            'view' => 'View payment gateways, without their keys',
            'create' => 'Add payment gateways',
            'edit' => 'Edit and check payment gateways',
            'delete' => 'Delete payment gateways',
        ],
        'channels' => [
            'view' => 'View channels and their addresses',
            'create' => 'Add channels',
            'edit' => 'Edit and test channels',
            'delete' => 'Delete channels',
        ],
        'redirects' => [
            'view' => 'View redirects',
            'create' => 'Add redirects, one or a list',
            'edit' => 'Edit redirects',
            'delete' => 'Delete redirects',
        ],
        'settings' => [
            'edit' => 'Editing site settings',
        ],
        'features' => [
            'view' => 'See which parts of the site are on',
            'edit' => 'Switch parts of the site on and off',
        ],
        'security' => [
            'view' => 'See the security events, sign-ups and blocked addresses',
            'manage' => 'Block addresses, pause the mail and delete unconfirmed accounts',
        ],
        'maintenance' => [
            'run' => 'Run migrations, seeders and cache commands',
        ],
        'themes' => [
            'manage' => "Choose the site's theme and edit its settings",
        ],
        'home' => [
            'view' => 'View the home page',
            'edit' => 'Edit and publish the home page',
        ],
        'pages' => [
            'view' => 'View pages',
            'create' => 'Create pages',
            'edit' => 'Edit and publish pages',
            'delete' => 'Move pages to the trash and delete them',
        ],
        'posts' => [
            'view' => 'View posts',
            'create' => 'Create posts',
            'edit' => 'Edit and publish posts',
            'delete' => 'Move posts to the trash and delete them',
        ],
        'categories' => [
            'view' => 'View categories',
            'create' => 'Create categories',
            'edit' => 'Edit categories',
            'delete' => 'Move categories to the trash and delete them',
        ],
        'tags' => [
            'view' => 'View tags',
            'create' => 'Create tags',
            'edit' => 'Edit tags',
            'delete' => 'Move tags to the trash and delete them',
        ],
        'text' => [
            'view' => 'View text blocks',
            'create' => 'Create text blocks',
            'edit' => 'Edit and publish text blocks',
            'delete' => 'Move text blocks to the trash and delete them',
        ],
        'contacts' => [
            'view' => 'View contacts blocks',
            'create' => 'Create contacts blocks',
            'edit' => 'Edit and publish contacts blocks',
            'delete' => 'Move contacts blocks to the trash and delete them',
        ],
        'slider' => [
            'view' => 'View sliders',
            'create' => 'Create sliders',
            'edit' => 'Edit and publish sliders',
            'delete' => 'Move sliders to the trash and delete them',
        ],
        'menu' => [
            'view' => 'View menus',
            'create' => 'Create menus',
            'edit' => 'Edit and publish menus',
            'delete' => 'Move menus to the trash and delete them',
        ],
    ],

];
