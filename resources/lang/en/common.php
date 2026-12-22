<?php

return [

    'actions' => [
        'back' => 'Back',
        'cancel' => 'Cancel',
        'collapse' => 'Collapse',
        'expand' => 'Expand',
        'close' => 'Close',
        'confirm' => 'Confirm',
        'confirm_run' => 'Run this action?',
        'record_gone' => 'This record no longer exists.',
        'continue' => 'Continue',
        'delete' => 'Delete',
        'more' => 'Actions',
        'save' => 'Save',
        'view' => 'View',
    ],

    'bulk' => [
        'selected' => 'Selected:',
        'clear' => 'Clear selection',
        'select' => 'Select ":title"',
        'confirm' => 'Run this on the selected record?|Run this on the :count selected records?',
    ],

    'filters' => [
        'all' => ':label: all',
    ],

    'fields' => [
        'confirm_password' => 'Confirm password',
        'current_password' => 'Current password',
        'email' => 'Email',
        'email_address' => 'Email address',
        'name' => 'Name',
        'new_password' => 'New password',
        'password' => 'Password',
    ],

    'copy' => [
        'action' => 'Copy',
        'done' => 'Copied',
        'failed' => 'The browser did not allow copying. Select the text and copy it.',
    ],

    'content_width' => [
        'label' => 'Page width: :state',
        'left' => 'Aligned left. Click to center',
        'center' => 'Centered. Click for full width',
        'full' => 'Full width. Click to align left',
    ],

    /*
    | Literal strings used inside Flux UI components. Mapped by
    | Hata\Support\Translation\VendorTranslations.
    */
    'menu' => [
        'toggle_submenu' => 'Show or hide :label',
    ],

    'flux' => [
        'character_count' => 'Character {current} of {total}',
        'choose_file' => 'Choose file',
        'choose_files' => 'Choose files',
        'clear_input' => 'Clear input',
        'close_modal' => 'Close modal',
        'copy_to_clipboard' => 'Copy to clipboard',
        'files' => 'files',
        'no_file_chosen' => 'No file chosen',
        'of' => 'of',
        'results' => 'results',
        'search' => 'Search...',
        'showing' => 'Showing',
        'to' => 'to',
        'toggle_password' => 'Toggle password visibility',
        'toggle_sidebar' => 'Toggle sidebar',
    ],

    'sortable' => [
        'handle' => 'movable item',
        'help' => 'Press Enter or Space to pick the item up, an arrow key up or down to move it, Enter or Space again to drop it there, Escape to cancel.',
        'help_tree' => 'Press Enter or Space to pick the item up, an arrow key up or down to move it, right or left to change its level, Enter or Space again to drop it there, Escape to cancel.',
        'grabbed' => 'Moving “:title”.',
        'position' => 'Position :position of :count.',
        'position_top' => 'Position :position of :count at the top level.',
        'position_under' => 'Position :position of :count under “:parent”.',
        'moved' => 'Moved to position :position of :count.',
        'moved_top' => 'Moved to the top level, position :position of :count.',
        'moved_under' => 'Now a sub-item of “:parent”, position :position of :count.',
        'cancelled' => 'Move cancelled.',
    ],
];
