<?php

return [
    'title' => 'Redirects',
    'label' => 'Redirect',
    'create' => 'Add redirect',
    'new' => 'New redirect',

    'sections' => [
        'addresses' => 'Addresses',
        'state' => 'State',
    ],

    'fields' => [
        'source' => 'Old address',
        'target' => 'New address',
        'status' => 'Kind',
        'note' => 'Note',
        'is_active' => 'Works',
    ],

    'hints' => [
        'source' => 'An address of this site that no longer opens, as it is in Google or in an old letter. You may paste the whole of it.',
        'target' => 'A page of this site, such as /about, or a full address of another site.',
        'status' => 'Permanent tells search engines to replace the old address with the new one.',
        'note' => 'For yourself: where the old address came from. Visitors never see it.',
        'is_active' => 'A redirect that is off is kept, and the old address answers "not found".',
    ],

    'statuses' => [
        '301' => 'Permanent (301)',
        '302' => 'Temporary (302)',
    ],

    'columns' => [
        'is_active' => 'On',
        'hits' => 'Times used',
        'last_hit_at' => 'Last used',
    ],

    'tabs' => [
        'unused' => 'Never used',
    ],

    'empty' => [
        'heading' => 'No redirects yet',
        'text' => 'Send visitors of an old address to the new page: one at a time, or a whole list at once.',
    ],

    'opens' => [
        'title' => 'This redirect does nothing for now',
        'text' => 'The site already answers at :address, and a page that opens always wins.',
    ],

    'paste' => [
        'action' => 'Paste a list',
        'submit' => 'Add redirects',
        'label' => 'Old and new addresses',
        'hint' => 'A pair a line: the old address, then the new one. Two columns copied from a spreadsheet will do; a comma or an arrow between them too. At most 5,000 lines.',
        'too_many' => 'At most :max lines at once.',
        'nothing' => 'There is nothing to add in this list.',
        'added' => '{1} :count redirect added.|[2,*] :count redirects added.',
        'more' => '{1} And :count more.|[2,*] And :count more.',
        'steps' => [
            'list' => 'List',
            'check' => 'Check',
        ],
        'states' => [
            'added' => 'Will be added',
            'repeated' => 'Already there',
            'wrong' => 'With a mistake',
        ],
    ],

    'problems' => [
        'source_empty' => 'The old address is missing.',
        'source_invalid' => 'The old address cannot be read.',
        'other_site' => 'The old address is on another site.',
        'target_empty' => 'The new address is missing.',
        'target_invalid' => 'The new address must start with / or with https://.',
        'too_long' => 'The address is too long.',
        'same' => 'The old and the new address are the same.',
        'loop' => 'The new address leads back to the old one.',
        'repeated' => 'This old address already has a redirect.',
    ],
];
