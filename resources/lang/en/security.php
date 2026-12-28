<?php

return [

    /*
    | What happened, as the list of security events names it.
    */

    'events' => [
        'sign_up_limit' => 'Too many sign-ups from one visitor',
        'sign_up_ceiling' => 'Too many sign-ups on the site',
        'reset_limit' => 'Too many password resets from one visitor',
        'reset_ceiling' => 'Too many password resets and confirmation emails on the site',
        'confirm_limit' => 'Too many confirmation emails asked for by one account',
        'sign_in_limit' => 'Too many failed sign-ins from one visitor',
        'bot' => 'A bot was caught in the sign-up form',
        'mail_paused' => 'The mail was paused',
        'mail_resumed' => 'The mail was resumed',
        'address_blocked' => 'An address was blocked',
        'address_unblocked' => 'An address was unblocked',
        'accounts_deleted' => 'Unconfirmed accounts were deleted',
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
        'sign_in_limit' => 'Too many failed attempts to log in from your address. Please try again in 10 minutes.',
    ],

];
