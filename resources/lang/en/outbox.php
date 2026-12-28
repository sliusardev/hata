<?php

return [
    'label' => 'Template',
    'open' => 'Open',
    'title' => 'Templates',
    'empty' => ['heading' => 'No messages yet', 'text' => 'A message appears here when the site or a package declares one.'],
    'columns' => ['group' => 'Group', 'name' => 'Message', 'audience' => 'For', 'where' => 'Goes to', 'is_active' => 'On'],
    'audience' => ['team' => 'The team', 'customer' => 'The customer'],
    'to_customer' => 'Email to the customer',
    'nobody' => 'Nobody gets it',
    'sections' => ['channels' => 'Channels', 'email' => 'Email', 'messengers' => 'Messengers', 'state' => 'State'],
    'channels_hint' => 'Email channels get the whole letter, the others the short text.',
    'messengers_hint' => '*Asterisks* make the text bold, `backticks` copy with a tap in Telegram. A line with nothing to put in it is left out. The link to the record follows the text.',
    'fields' => ['layout' => 'Layout', 'subject' => 'Subject', 'intro' => 'Opening', 'outro' => 'Closing', 'short' => 'Short text', 'is_active' => 'Send this message'],
    'hints' => [
        'layout' => 'How the letter looks.',
        'is_active' => 'When off, nothing is sent.',
        'placeholders' => 'Click to insert where the cursor is. It is replaced by the value when the message is sent.',
    ],
    'errors' => ['placeholders' => 'This message has no :names.'],
    'actions' => ['preview' => 'Preview', 'send_test' => 'Send a test', 'default_words' => 'Default words'],
    'preview' => ['computer' => 'Computer width', 'phone' => 'Phone width', 'short' => 'Messenger text', 'fell_back' => 'The chosen layout cannot be used, so the standard one is shown and sent. The log says why.'],
    'test' => ['sent' => 'The test is sent', 'failed' => 'The test failed', 'no_channel' => 'Tick an active channel first'],
];
