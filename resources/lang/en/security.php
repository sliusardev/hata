<?php

return [

    /*
    | What happened, as the list of security events names it.
    */

    'events' => [
        'sign_up_limit' => 'Too many sign-ups from one visitor',
        'sign_up_ceiling' => 'Too many sign-ups on the site',
        'reset_request' => 'A password reset was asked for',
        'reset_limit' => 'Too many password resets from one visitor',
        'reset_ceiling' => 'Too many password resets and confirmation emails on the site',
        'confirm_limit' => 'Too many confirmation emails asked for by one account',
        'sign_in_limit' => 'Too many failed sign-ins from one visitor',
        'bot' => 'A bot was caught in the sign-up form',
        'bot_check' => 'The check for robots was not passed',
        'mail_paused' => 'The mail was paused',
        'mail_resumed' => 'The mail was resumed',
        'address_blocked' => 'An address was blocked',
        'address_unblocked' => 'An address was unblocked',
        'accounts_deleted' => 'Unconfirmed accounts were deleted',
        'impersonation_started' => 'Signed in as a user',
        'impersonation_ended' => 'Returned from a user’s account',
    ],

    /*
    | What a visitor reads on the form when a limit is reached.
    */

    'refused' => [
        'sign_up_limit' => 'Too many sign-ups from your address. Please try again in an hour.',
        'sign_up_ceiling' => 'We are not taking new sign-ups right now. Please try again in an hour.',
        'reset_limit' => 'Too many password reset requests from your address. Please try again in an hour.',
        'reset_ceiling' => 'We cannot send emails right now. Please try again in an hour.',
        'confirm_limit' => 'Too many emails asked for. Please try again in an hour.',
        'correct_limit' => 'Too many attempts. Please try again in a minute.',
        'sign_in_limit' => 'Too many failed attempts to log in from your address. Please try again in 10 minutes.',
        'bot_check' => 'We could not make sure that you are not a robot. Please wait for the check above the button and try again.',
    ],

    /*
    | The pause of the mail and the letters it holds.
    */

    'mail' => [
        'kinds' => [
            'confirmation' => 'Confirm the email',
            'reset' => 'Password reset',
            'form' => 'Messages of the forms',
            'outgoing' => 'Messages of the site',
            'other' => 'Other letters',
        ],
        'interrupted' => 'Sending was interrupted, so the letter may have gone. It is not sent again.',
        'unreadable' => 'The letter cannot be read: the site\'s key (APP_KEY) was changed.',
        'bell' => [
            'title' => 'Held letters will be deleted tomorrow',
            'body' => ':count letter was held almost 14 days ago and is still not sent. Tomorrow it will be deleted.|:count letters were held almost 14 days ago and are still not sent. Tomorrow they will be deleted.',
        ],
    ],

    /*
    | The Security pages of the admin.
    */

    'title' => 'Site security',

    'state' => [
        'title' => 'State',
        'now' => 'Right now',
        'sending' => 'The mail is being sent',
        'paused' => 'The site\'s mail is paused',
        'since' => 'Since :time.',
        'since_by' => 'Since :time, by :name.',
        'waiting' => 'Letters that wait',
        'registration_hint' => 'Turn it off during an attack: the sign-up page closes at once, and whoever has an account still signs in.',
        'email_waits' => 'An email waits while the mail is paused. Choose a messenger too, so the notice reaches you in time.',
    ],

    'bar' => [
        'text' => 'Letters wait and are sent once you resume it.',
        'link' => 'Open Site security',
    ],

    'pause' => [
        'action' => 'Pause the mail',
        'heading' => 'Pause all the site\'s mail?',
        'description' => 'No letter leaves the site: confirmations, password resets, messages of the forms. They are kept for 14 days, and sent when you resume.',
        'done' => 'The mail is paused',
    ],

    'resume' => [
        'action' => 'Resume the mail',
        'heading' => 'Resume the mail',
        'description' => 'Everything that waits is sent, a part a minute. Tick a kind only if its letters are not to be sent.',
        'delete' => 'Delete instead of sending',
        'delete_hint' => 'What is ticked is deleted for good.',
        'kind' => ':count letter would be deleted|:count letters would be deleted',
        'nothing' => 'No letters wait.',
        'done' => 'The mail is resumed',
    ],

    'failed' => [
        'title' => 'Letters that were not sent',
        'text' => 'They were tried several times and are not tried again by themselves.',
        'kinds' => 'By kind',
        'retry' => 'Try again',
        'delete' => 'Delete',
        'retried' => ':count letter will be tried again|:count letters will be tried again',
        'delete_heading' => 'Delete the letters that were not sent?',
        'delete_text' => ':count letter will be deleted for good.|:count letters will be deleted for good.',
        'deleted' => ':count letter deleted|:count letters deleted',
    ],

    'limits' => [
        'title' => 'Limits',
        'description' => 'How often guests may do it before the site refuses. 0 means no limit.',
        'sign_ups_per_visitor' => 'Sign-ups from one visitor an hour',
        'sign_ups_per_visitor_hint' => 'People at one office or on one mobile network may share an address.',
        'sign_ups_per_hour' => 'Sign-ups on the whole site an hour',
        'sign_ups_per_hour_hint' => 'Above it nobody can sign up until the hour ends, and you get a notice.',
        'resets_per_visitor' => 'Password resets from one visitor an hour',
        'resets_per_visitor_hint' => 'Counted whether the mailbox is known or not.',
        'resets_per_hour' => 'Password resets and repeated confirmations on the whole site an hour',
        'resets_per_hour_hint' => 'Above it these letters are refused until the hour ends, and you get a notice.',
        'sign_in_failures' => 'Failed sign-ins from one visitor in 10 minutes',
        'sign_in_failures_hint' => 'A successful sign-in does not count.',
        'mails_per_minute' => 'Letters sent a minute after a pause',
        'mails_per_minute_hint' => 'So the mail provider does not take the held letters for spam. At least 1.',
    ],

    'bot_check' => [
        'title' => 'Check for robots',
        'description' => 'Cloudflare Turnstile checks who signs up or asks for a password reset, mostly without a question. It is free: create a widget for the site\'s domain in the Cloudflare dashboard and copy its two keys. Public forms switch it on one by one.',
        'site_key' => 'Site key',
        'site_key_missing' => 'Enter the site key too: they work only together.',
        'secret' => 'Secret key',
        'secret_hint' => 'Stored encrypted. The check is on once both keys are saved.',
        'secret_keep' => 'Leave empty to keep the saved key. A new site key needs its own secret key. To switch the check off, clear the site key.',
        'secret_env' => 'The keys are in the server\'s settings (.env) and work already. Type here to use others. To switch the check off, remove them there.',
        'works' => 'The keys work.',
        'mismatch' => 'Cloudflare refuses the answers of this widget: the site key and the secret key are of two different widgets. Nobody can sign up or reset a password. Copy both keys from one widget, or clear the site key.',
        'unknown' => 'Cloudflare did not answer or does not take the secret key, so people are let through without the check.',
        'secret_again' => 'Enter the secret key of this site key.',
        'secret_wrong' => 'Cloudflare does not know this secret key. Copy it again.',
        'preview' => 'This is what a visitor sees. If there is an error here, the site key is wrong or the domain is not in the widget\'s list, and nobody can sign up or reset a password until it is corrected.',
        'no_script' => 'Turn on JavaScript to send this form.',
    ],

    'notice' => [
        'title' => 'The notice of an attack',
        'description' => 'When a limit of the whole site is reached, everyone who may manage security gets a notice in the bell, at most once an hour.',
        'channels' => 'Send it to these channels too',
        'no_channels' => 'No channels are connected yet.',
        'body' => 'The site refuses more until the hour ends. See where the requests come from, block an address or its network, or pause the mail.',
        'events' => 'See the addresses',
        'sign_ups' => 'See the sign-ups',
        'pause' => 'Pause the mail',
        'site' => 'Site',
        'what' => 'What to do',
    ],

    'proxy' => [
        'heading' => 'The site does not see its visitors\' addresses',
        'text' => 'Requests come through a proxy (:address) the site does not trust, so all visitors seem to have one address. The limits then count everybody together, and a block would shut out all. Ask your developer to add the proxy in bootstrap/app.php:',
    ],

    'stats' => [
        'hour' => 'Sign-ups in the last hour',
        'day' => 'Sign-ups in the last day',
        'refused' => 'Refused in the last day',
        'waiting' => 'Letters that wait',
    ],

    'events_page' => [
        'impersonated' => 'As :name',
        'title' => 'Events',
        'tabs' => [
            'all' => 'All',
            'busiest' => 'Busiest addresses of the last day',
        ],
        'what' => 'What happened',
        'address' => 'Address',
        'who' => 'Who',
        'count' => 'Times',
        'when' => 'When',
        'accounts' => ':count account|:count accounts',
        'letters' => ':count letter deleted|:count letters deleted',
        'empty' => [
            'heading' => 'Nothing has happened',
            'text' => 'Refused sign-ups, caught bots, blocks and pauses are listed here for 30 days.',
        ],
    ],

    'blocked' => [
        'title' => 'Blocked addresses',
        'by_hand' => 'Hata blocks nobody by itself. Mobile operators and offices put many people behind one address, so a block may shut out real customers: prefer a short term.',
        'block' => 'Block',
        'heading' => 'Block an address',
        'description' => 'Visitors from it cannot open any page of the site.',
        'network' => 'Address',
        'network_hint' => 'One address or a network: 203.0.113.7, 203.0.113.0/24, 2001:db8:1:1::/64. The widest is /16, for IPv6 /32.',
        'term' => 'For how long',
        'terms' => [
            'hour' => 'An hour',
            'day' => 'A day',
            'month' => 'A month',
            'forever' => 'For good',
        ],
        'reason' => 'Reason',
        'reason_hint' => 'For yourself and your colleagues. The visitor does not see it.',
        'until' => 'Until',
        'who' => 'Who blocked',
        'when' => 'Blocked on',
        'done' => ':address is blocked',
        'unblock' => 'Unblock',
        'unblock_heading' => 'Unblock the address?',
        'unblock_text' => 'Visitors from :address will open the site again.',
        'unblocked' => 'The address is unblocked',
        'empty' => [
            'heading' => 'No address is blocked',
            'text' => 'Block one here, or from its row in Events and Sign-ups.',
        ],
        'errors' => [
            'invalid' => 'This is not an address or a network.',
            'wide' => 'This network is too wide: the widest is /16, for IPv6 /32.',
            'own' => 'Your own address is in it: you would lock yourself out.',
            'server' => 'The site\'s own server is in it.',
        ],
    ],

    'sign_ups' => [
        'title' => 'Sign-ups',
        'email' => 'Email',
        'state' => 'Confirmation',
        'states' => [
            'confirmed' => 'Confirmed',
            'unconfirmed' => 'Not confirmed',
            'not_asked' => 'Was not asked',
        ],
        'spans' => [
            '1h' => 'The last hour',
            '24h' => 'The last day',
            '7d' => 'The last 7 days',
            '30d' => 'The last 30 days',
        ],
        'only_from' => 'Only from this address',
        'all_addresses' => 'Only :address',
        'empty' => [
            'heading' => 'Nobody has signed up',
            'text' => 'Whoever signs up on the site is listed here.',
        ],
        'clean_up' => [
            'action' => 'Delete unconfirmed',
            'heading' => 'Delete the accounts that never confirmed?',
            'question' => '{0} There is no unconfirmed account for the time and the address of the list.|{1} :count account of the time and the address of the list never confirmed its email. It will be deleted for good.|[2,*] :count accounts of the time and the address of the list never confirmed their email. They will be deleted for good.',
            'spares' => 'Staff and whoever has an order or any other record stay.',
            'paused' => 'The mail is paused, so these people could not confirm: their letters wait.',
            'running' => 'Deleting the accounts. Keep this page open.',
            'progress' => ':done of :total',
            'deleted' => '{0} No account was deleted|{1} :count account deleted|[2,*] :count accounts deleted',
            'spared' => ':count account was kept: something hangs on it, or its email was confirmed meanwhile.|:count accounts were kept: something hangs on them, or their emails were confirmed meanwhile.',
        ],
    ],

];
