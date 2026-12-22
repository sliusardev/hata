<?php

return [
    'thanks' => [
        'title' => 'Thank you',
        'text' => 'Your message has been sent.',
        'home' => 'To the home page',
    ],

    'refused' => [
        'title' => 'The message was not sent',
        'not_found' => 'There is no such form.',
        'inactive' => 'This form no longer takes messages.',
        'method' => 'This address takes only what a form sends.',
        'domain' => 'This form does not take messages from the site you came from.',
        'too_large' => 'The message is too long. Go back, shorten it and send it again.',
        'rate_limited' => 'Too many messages in a short time. Go back and try again in a few minutes.',
        'invalid' => 'The message could not be read.',
        'empty' => 'Nothing was filled in. Go back, fill in the form and send it again.',
    ],

    'channels' => [
        'email' => [
            'label' => 'Email',
            'recipients' => 'Recipients',
            'recipients_hint' => 'One address a line. The site\'s mail settings are used.',
            'recipients_invalid' => 'Enter valid email addresses, one a line, :max at most.',
        ],
        'webhook' => [
            'label' => 'Webhook',
            'url' => 'Address',
            'authorization' => 'Authorization',
            'authorization_none' => 'None',
            'authorization_bearer' => 'Bearer token',
            'authorization_basic' => 'User name and password',
            'token' => 'Token',
            'username' => 'User name',
            'password' => 'Password',
            'secret' => 'Signing secret',
            'secret_hint' => 'When it is set, every request is signed, so the receiver can check that it comes from this site.',
        ],
    ],

    'errors' => [
        'unexpected' => 'Something went wrong while sending. Details are in the site\'s log.',
        'interrupted' => 'Sending was interrupted during the last attempt.',
        'channel_deleted' => 'The channel has been deleted.',
        'channel_off' => 'The channel is switched off.',
        'channel_unknown' => 'The site no longer has this kind of channel.',
        'settings_unreadable' => 'The channel\'s settings cannot be read. Save them again.',
        'recipients' => 'The channel has no valid recipient.',
        'mail' => 'The letter could not be handed to the mail server.',
        'mail_refused' => 'The mail server refused the letter (code :code).',
        'address' => 'The address cannot be used: it must start with http:// or https:// and lead to a public server.',
        'unreachable' => 'The server did not answer.',
        'http' => 'The server answered with code :code.',
    ],

    'mail' => [
        'subject' => 'New message #:number: :form',
        'page' => 'Sent from the page',
        'open' => 'Open the message',
    ],

    'test' => [
        'name' => 'Name',
        'message' => 'Message',
        'text' => 'This is a test message. The channel works.',
    ],
];
