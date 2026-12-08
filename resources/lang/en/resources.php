<?php

return [
    'menu' => [
        'group' => 'Data',
    ],

    'list' => [
        'count' => ':count record|:count records',
        'create' => 'Add',
        'search' => 'Search',
        'select_all' => 'Select every record on the page',
        'empty' => [
            'title' => 'Nothing here yet',
            'description' => 'The records you add will be listed here.',
        ],
        'no_results' => [
            'title' => 'Nothing found',
            'description' => 'Try another search or clear the filters.',
            'clear' => 'Clear filters',
        ],
    ],

    'table' => [
        'empty' => [
            'title' => 'Nothing to show',
            'description' => 'There are no rows here yet.',
        ],
    ],

    'form' => [
        'new' => 'New :label',
        'save' => 'Save',
        'saved' => 'Changes saved.',
        'created' => '“:title” created.',
        'unsaved' => 'Unsaved changes',
        'shortcut' => ':key+S to save',
        'read_only' => 'You can view this record but not change it.',
        'leave' => [
            'title' => 'Leave without saving?',
            'body' => 'The changes you made on this page will be lost.',
            'submit' => 'Leave without saving',
            'save' => 'Save and go',
        ],
    ],

    'actions' => [
        'view' => 'View',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'delete_heading' => 'Delete the record?',
        'delete_confirm' => '“:title” will be deleted for good. This cannot be undone.',
    ],

    'messages' => [
        'deleted' => '“:title” deleted.',
        'deleted_many' => ':count record deleted.|:count records deleted.',
        'in_use' => '“:title” is in use by other records, so it was not deleted.',
        'refused_many' => ':count picked record was not deleted: it is in use, or your role may not delete it.|:count picked records were not deleted: they are in use, or your role may not delete them.',
        'rows_in_use' => 'A removed row of “:label” is in use by other records, so it cannot be removed. Put it back, or remove what uses it first.',
    ],

    'belongs_to' => [
        'none' => '— None —',
        'choose' => 'Choose…',
        'clear' => 'Clear',
        'dialog_title' => 'Choose: :label',
        'search' => 'Search',
        'not_found' => 'Nothing found.',
        'more' => 'The first :count matches are shown. Type more to narrow them.',
    ],

    'related' => [
        'add' => 'Add',
        'empty' => 'Nothing here yet.',
    ],

    'filters' => [
        'toggle' => [
            'yes' => 'Yes',
            'no' => 'No',
        ],
        'date' => [
            'today' => 'Today',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            'year' => 'This year',
        ],
    ],

    'usage' => [
        'record' => ':type: :title',
    ],
];
