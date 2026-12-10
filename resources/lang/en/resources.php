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
        'translations' => 'Languages',
        'language' => 'Language',
        'all_languages' => 'All languages',
    ],

    'table' => [
        'empty' => [
            'title' => 'Nothing to show',
            'description' => 'There are no rows here yet.',
        ],
    ],

    'form' => [
        'new' => 'New :label',
        'created' => '“:title” created.',
        'read_only' => 'You can view this record but not change it.',
        'language' => [
            'title' => 'Language and translations',
            'choose' => 'Language of the record',
            'this' => 'language of this record',
            'after_save' => 'Translations into other languages can be added once the record is saved.',
        ],
        'translation' => [
            'title_empty' => 'A new translation of “:title” (:language)',
            'title_copy' => 'A copy of “:title” (:language)',
            'text' => 'Nothing is stored until you save. The values shared by every language are already those of the other translations.',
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
        'trashed' => ':label (in the trash)',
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

    'translations' => [
        'taken' => 'This record already has a translation in this language (perhaps in the trash).',
        'inactive' => 'New records can only be added in a switched-on language.',
        'cannot_link' => 'These records cannot be linked: one of them is in the trash, they are already linked, or it belongs elsewhere.',
        'alone' => 'This record has no translations to unlink from.',
        'trashed' => 'A record in the trash cannot be changed. Restore it first.',
        'unlink' => 'Unlink',
        'unlink_self' => 'Unlink this record from its translations',
        'unlink_title' => 'Unlink from translations?',
        'unlink_confirm' => '“:title” will stop being a translation. Nothing is deleted: the record stays on its own, and the other translations stay linked to each other.',
        'unlinked' => '“:title” is no longer linked to translations.',
        'linked' => '“:title” is now a translation of this record.',
        'choose_title' => 'Choose a translation: :language',
        'choose_description' => 'Records in this language that have no translations yet. The one you choose becomes the translation of this record.',
        'choose_empty' => 'There are no records in this language without translations.',
        'search' => 'Search by title',
        'not_found' => 'Nothing found.',
        'more' => 'The first :count are shown. Narrow the search to find the others.',
        'differences' => 'Linking gives this record the values every translation shares:',
        'link' => 'Link',
        'value_yes' => 'yes',
        'value_no' => 'no',
    ],

    'usage' => [
        'record' => ':type: :title',
    ],
];
