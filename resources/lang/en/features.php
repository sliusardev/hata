<?php

return [
    'title' => 'Features',
    'description' => 'Parts of the site you can switch off for a while. A change shows on the site at once.',
    'none' => 'This site has no features to switch.',
    'all' => 'All',
    'categories_label' => 'Categories',
    'categories' => [
        'site' => 'Site',
    ],
    'search' => 'Search by name',
    'not_found' => 'Nothing found.',
    'off_badge' => 'Off',
    'switch' => 'Switch on or off: :feature',
    'view_only' => 'You can see the features but not switch them.',
    'turn_off' => [
        'title' => 'Switch off “:feature”?',
        'body' => 'This part disappears from the site for every visitor at once. Nothing is deleted: you can switch it on again at any time.',
        'submit' => 'Switch off',
    ],
    'off_link' => 'Open Features',
    'forms' => [
        'label' => 'Contact forms',
        'description' => 'Visitors can send messages through the forms on the site. Off, the forms disappear and nothing is accepted; messages you already have stay.',
        'off_heading' => 'Forms are off for the whole site',
        'off_message' => 'Visitors do not see the forms, and no messages are accepted. The ones already here stay.',
    ],
    'payments' => [
        'label' => 'Online payment',
        'description' => 'Customers can pay online. Off, no new payment can be started; notices from the payment services, captures and refunds still work.',
        'off_heading' => 'Online payment is off for the whole site',
        'off_message' => 'Nobody can start a new payment. Captures, refunds and notices from the payment services still work.',
    ],
    'messages' => [
        'turned_on' => '“:feature” is on.',
        'turned_off' => '“:feature” is off.',
        'unknown' => 'There is no such feature.',
    ],
];
