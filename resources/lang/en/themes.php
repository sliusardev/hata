<?php

return [
    'title' => 'Themes',
    'description' => 'How the public site looks. Choose a theme, or keep the built-in look of Hata.',
    'empty' => 'There are no themes in the themes folder of the site yet. A theme added there appears here.',
    'active' => 'Active',
    'version' => 'Version :version',
    'author' => 'By :author',
    'no_screenshot' => 'No preview image',

    'columns' => [
        'screenshot' => 'Preview image',
        'name' => 'Name',
        'active' => 'In use',
        'meta' => 'Version and author',
        'description' => 'Description',
        'problem' => 'Status',
    ],

    'builtin' => [
        'name' => 'Hata (built-in)',
        'description' => 'The plain, readable look that comes with Hata. It is used while no theme is chosen, and for every kind of page a theme does not draw itself.',
    ],

    'actions' => [
        'activate' => 'Activate',
        'settings' => 'Settings',
        'preview' => 'Preview',
    ],

    'broken' => [
        'heading' => 'This theme cannot be used',
    ],

    'failed' => [
        'heading' => 'This theme could not be put in use',
    ],

    'fallbacks' => [
        'heading' => 'Uses the built-in look for',
        'none' => 'Draws every kind of page itself',
    ],

    'kinds' => [
        'entry' => 'Records',
        'list' => 'Lists',
        'term' => 'Terms',
        'home' => 'Home page',
        'error' => 'Error pages',
        'resource' => 'Resource pages',
    ],

    'active_missing' => [
        'heading' => 'The active theme is missing',
        'text' => 'The theme ":key" is chosen, but its folder is gone. The site uses the built-in look until you activate another theme.',
    ],

    'active_broken' => [
        'heading' => 'The active theme cannot be used',
        'text' => 'The theme ":name" is chosen, but it cannot be loaded. The site uses the built-in look until the theme is fixed and activated again, or you activate another one.',
    ],

    'confirm' => [
        'heading' => 'Activate the theme?',
        'text' => 'From now on the public site is drawn by ":name" for every visitor.',
        'builtin_text' => 'From now on the public site uses the built-in look of Hata for every visitor.',
        'submit' => 'Activate',
    ],

    'activated' => 'The theme ":name" is active.',
    'activated_builtin' => 'The site uses the built-in look.',
    'activate_failed' => 'The theme ":name" could not be loaded, so it was not activated.',
    'not_available' => 'That theme is not available.',

    'links' => [
        'title' => 'Asset links',
        'description' => 'The web server can serve the CSS, scripts and images of a theme straight from public/themes, which is faster than through the app. The addresses of the files stay the same either way.',
        'linked' => 'The files of ":name" are served by the web server.',
        'not_linked' => 'The files of ":name" are served by the app.',
        'no_assets' => 'The theme ":name" has no assets folder, so there is nothing to link.',
        'no_theme' => 'No theme is active. Linking still prepares the files of every theme in the folder.',
        'button' => 'Link assets',
        'done' => 'The theme files are linked.',
        'served_by_app' => 'Not every theme could be linked: this server may not allow links, or the assets folder of a theme holds files the web server should not serve. The app keeps serving those files, so the site works as before.',
    ],

    'settings' => [
        'too_large' => "The theme's settings are too large to store (at most 60,000 bytes). Shorten the longest texts.",
        'usage' => 'Theme setting: :label',
    ],

    'preview' => [
        'started' => 'You are previewing ":name". Only you see the site this way.',
        'stopped' => 'The preview has ended.',
        'failed' => 'The theme ":name" could not be loaded, so it cannot be previewed.',
        'strip' => 'You are previewing the theme ":name"',
        'strip_note' => 'only you see the site this way',
        'strip_failed' => 'The theme ":name" could not be loaded, so this page uses the built-in look',
        'strip_failed_note' => 'the themes page says why',
        'strip_label' => 'Theme preview',
        'stop' => 'Stop preview',
        'activate' => 'Activate',
        'callout_heading' => 'You are previewing ":name"',
        'callout_text' => 'The public pages you open are drawn by this theme, for you only. Visitors see the active theme.',
        'open_site' => 'Open the site',
    ],

    'settings_page' => [
        'title' => 'Settings of :name',
        'description' => 'What the theme lets you change: texts, colours, images. Saved together.',
        'description_tabs' => 'What the theme lets you change: texts, colours, images. Each tab is saved on its own.',
        'tabs' => 'Settings tabs',
        'unsaved' => [
            'heading' => 'Unsaved changes',
            'leave_body' => 'This tab has unsaved changes. If you leave it, they will be lost.',
            'leave' => 'Leave without saving',
        ],
        'inactive' => 'The theme ":name" is not active. Its settings are kept and apply as soon as it is activated, so you can prepare them now.',
        'in_language' => ':label (:language)',
        'saved' => 'The theme settings are saved.',
    ],
];
