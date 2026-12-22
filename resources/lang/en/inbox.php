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
        'title' => 'Channels',
        'columns' => [
            'type' => 'Channel',
            'target' => 'Where to',
            'is_active' => 'On',
        ],
        'empty' => [
            'heading' => 'No channels yet',
            'text' => 'Messages are kept in the admin. Add a channel to get them by email or pass them to another system.',
        ],
        'add' => 'Add :channel',
        'is_active' => 'Send messages through this channel',
        'added' => 'Channel added. Send a test to check it.',
        'saved' => 'Channel saved.',
        'send_test' => 'Send a test',
        'test_sent' => 'The test message was sent.',
        'test_failed' => 'The test message was not sent',
        'unreadable' => 'The settings cannot be read',
        'unreadable_help' => 'The saved settings cannot be read: the site\'s APP_KEY was changed. Enter them again, passwords and tokens too.',

        'email' => [
            'add' => 'Add email',
            'label' => 'Email',
            'recipients' => 'Recipients',
            'recipients_hint' => 'One address a line. The site\'s mail settings are used.',
            'recipients_invalid' => 'Enter valid email addresses, one a line, :max at most.',
        ],
        'webhook' => [
            'add' => 'Add webhook',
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

    'status' => [
        'new' => 'New',
        'read' => 'Read',
        'archived' => 'Archived',
        'spam' => 'Spam',
    ],

    'delivery_status' => [
        'pending' => 'Waiting',
        'sent' => 'Sent',
        'failed' => 'Failed',
    ],

    'bell' => [
        'title' => 'New message',
        'body' => ':form, #:number',
        'open' => 'Open',
    ],

    'messages' => [
        'title' => 'Messages',
        'label' => 'Message',
        'record' => 'Message #:number',
        'no_sender' => 'Nothing filled in',
        'nothing_filled' => 'Nothing was filled in.',
        'note_hint' => 'Only for those who work in the admin.',
        'empty' => [
            'heading' => 'No messages yet',
            'text' => 'What visitors send through your forms appears here.',
            'form_text' => 'What visitors send through this form appears here. Its address and an example of HTML are in the Edit tab.',
        ],
        'tabs' => [
            'new' => 'New',
            'all' => 'All',
            'archive' => 'Archive',
            'spam' => 'Spam',
        ],
        'columns' => [
            'sender' => 'From',
            'contact' => 'Contact',
            'form' => 'Form',
            'number' => 'Number',
            'created_at' => 'Received',
        ],
        'sections' => [
            'fields' => 'Message',
            'note' => 'Note',
            'details' => 'Details',
        ],
        'details' => [
            'form' => 'Form',
            'number' => 'Number',
            'created_at' => 'Received',
            'read_at' => 'Read',
            'page_url' => 'Sent from the page',
            'user_agent' => 'Browser',
            'ip' => 'IP address, shortened',
        ],
        'actions' => [
            'open' => 'Open',
            'reply' => 'Reply',
            'mark_read' => 'Mark as read',
            'archive' => 'Archive',
            'unarchive' => 'Take out of the archive',
            'spam' => 'Spam',
            'not_spam' => 'Not spam',
        ],
        'done' => [
            'read' => ':count message marked as read.|:count messages marked as read.',
            'archived' => 'The message is in the archive.',
            'archived_many' => ':count message moved to the archive.|:count messages moved to the archive.',
            'unarchived' => 'The message is out of the archive.',
            'spam' => 'The message is in spam.',
            'not_spam' => 'The message is new again.',
        ],
    ],

    'deliveries' => [
        'title' => 'Sent on',
        'columns' => [
            'channel' => 'Channel',
            'target' => 'Where to',
            'status' => 'Result',
        ],
        'empty' => [
            'heading' => 'Not sent on',
            'text' => 'The form had no channels when this message came.',
        ],
        'attempts' => ':count attempt|:count attempts',
        'next' => 'next attempt :time',
        'send_again' => 'Send again',
        'sent' => 'Sent.',
        'not_sent' => 'Not sent',
    ],

    'forms' => [
        'title' => 'Forms',
        'label' => 'Form',
        'new' => 'New form',
        'create' => 'Add form',
        'address_hint' => 'Put it into the action of any HTML form, on this site or another.',
        'example_hint' => 'The field names are up to you. Keep the hidden _gotcha field: it catches bots.',
        'delete_denied' => 'The form has messages, and you have no permission to delete messages.',
        'delete_with_messages' => '{0} The form has no messages. It is deleted for good.|{1} The form is deleted for good with its :count message.|[2,*] The form is deleted for good with its :count messages.',
        'empty' => [
            'heading' => 'No forms yet',
            'text' => 'Add a form to get an address that any HTML form can send to.',
        ],
        'columns' => [
            'new' => 'New',
            'total' => 'Messages',
        ],
        'edit_tab' => 'Edit',
        'sections' => [
            'address' => 'Address',
            'settings' => 'Settings',
            'protection' => 'Protection',
            'example' => 'Example',
            'state' => 'State',
        ],
        'fields' => [
            'name' => 'Name',
            'key' => 'Key',
            'address' => 'Address',
            'redirect_url' => 'Page after sending',
            'allowed_domains' => 'Allowed sites',
            'rate_limit' => 'Messages from one visitor in 10 minutes',
            'is_active' => 'Takes messages',
            'notifies' => 'Notify about new messages',
        ],
        'hints' => [
            'name' => 'Shown in the admin and in letters.',
            'key' => 'For the site\'s code: hata_form_url(\'contact\'). Lowercase letters, digits and hyphens.',
            'redirect_url' => 'A full address or a page of this site, such as /thanks. Empty: Hata\'s thank-you page.',
            'allowed_domains' => 'One a line. Empty: any site may send. This site always may.',
            'rate_limit' => 'More than that is refused.',
            'is_active' => 'Off: the address answers that the form is closed.',
            'notifies' => 'Under the bell of everyone who may view messages.',
        ],
        'errors' => [
            'redirect_url' => 'Enter an address that starts with http:// or https://, or a page of this site that starts with /.',
            'allowed_domains' => 'Enter domains such as example.com, one a line, :max at most.',
        ],
        'example' => [
            'name' => 'Name',
            'email' => 'Email',
            'message' => 'Message',
            'send' => 'Send',
        ],
    ],
];
