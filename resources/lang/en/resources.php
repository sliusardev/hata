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
        'language' => 'Language',
        'all_languages' => 'All languages',
        'status' => 'Status',
        'tabs' => [
            'all' => 'All',
            'published' => 'Published',
            'drafts' => 'Drafts',
            'scheduled' => 'Scheduled',
            'trash' => 'Trash',
        ],
        'empty_tab' => [
            'title' => 'Nothing in this tab',
            'description' => 'Records appear here when their state matches it.',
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
        'created' => '“:title” created.',
        'read_only' => 'You can view this record but not change it.',
        'save_publish' => 'Publish',
        'save_schedule' => 'Schedule',
        'save_draft' => 'Save draft',
        'publication' => [
            'title' => 'Publication',
            'status' => 'Status',
            'draft' => 'Draft',
            'published' => 'Published',
            'draft_only' => 'Publishing needs the right to edit, so this is saved as a draft. An editor can publish it.',
            'forbidden' => 'Publishing or scheduling needs the right to edit these records. Save it as a draft.',
            'date' => 'Publication date',
            'timezone' => 'Time zone: :timezone',
            'scheduled_hint' => 'The date is in the future: the record is published then.',
            'now_hint' => 'Without a date, the record is dated the moment you save it.',
        ],
        'language' => [
            'choose' => 'Language of the record',
            'this' => 'language of this record',
            'after_save' => 'Translations into other languages can be added once the record is saved.',
        ],
        'translation' => [
            'title_empty' => 'A new translation of “:title” (:language)',
            'title_copy' => 'A copy of “:title” (:language)',
            'text' => 'Nothing is stored until you save. The values shared by every language are already those of the other translations.',
            'shared_locked' => 'The fields shared by every language keep the other translations’ values: changing them needs the right to edit.',
        ],
    ],

    'actions' => [
        'view' => 'View',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'delete_heading' => 'Delete the record?',
        'delete_confirm' => '“:title” will be deleted for good. This cannot be undone.',
        'publish' => 'Publish',
        'unpublish' => 'Unpublish',
        'restore' => 'Restore',
        'force_delete' => 'Delete for good',
    ],

    'messages' => [
        'deleted' => '“:title” deleted.',
        'deleted_many' => ':count record deleted.|:count records deleted.',
        'trashed' => '“:title” moved to the trash.',
        'trashed_many' => ':count record moved to the trash.|:count records moved to the trash.',
        'in_use' => '“:title” is in use by other records, so it was not deleted.',
        'refused_many' => ':count picked record was not deleted: it is in use, or your role may not delete it.|:count picked records were not deleted: they are in use, or your role may not delete them.',
        'published' => '“:title” is published.',
        'unpublished' => '“:title” is unpublished.',
        'published_many' => ':count record published.|:count records published.',
        'unpublished_many' => ':count record unpublished.|:count records unpublished.',
        'status_refused_many' => ':count picked record was not changed: it is in the trash, or your role may not edit it.|:count picked records were not changed: they are in the trash, or your role may not edit them.',
        'rows_in_use' => 'A removed row of “:label” is in use by other records, so it cannot be removed. Put it back, or remove what uses it first.',
    ],

    'trash' => [
        'removal' => 'Deletion',
        'removed_on' => 'Will be deleted on :date',
        'badge' => 'In the trash',
        'title' => 'This record is in the trash',
        'removal_text' => 'It will be deleted for good on :date.',
        'restore_hint' => 'Restore it to edit it again.',
        'no_restore' => 'Restoring it needs the right to edit.',
        'move' => 'Move to trash',
        'move_heading' => 'Move the record to the trash?',
        'move_confirm' => '“:title” goes to the trash. You can restore it within :count day.|“:title” goes to the trash. You can restore it within :count days.',
        'move_many_heading' => 'Move the record to the trash?|Move the records to the trash?',
        'move_many_confirm' => 'The selected records go to the trash. You can restore them within :count day.|The selected records go to the trash. You can restore them within :count days.',
        'delete_heading' => 'Delete the record for good?',
        'delete_record_confirm' => '“:title” will be deleted for good. This cannot be undone.',
        'delete_many_confirm' => 'The selected records will be deleted for good. This cannot be undone.',
        'deleted' => '“:title” is deleted for good.',
        'deleted_many' => ':count record deleted for good.|:count records deleted for good.',
        'not_trashed' => 'Move the record to the trash before deleting it for good.',
        'restored' => '“:title” is restored.',
        'restored_many' => ':count record restored.|:count records restored.',
        'restore_refused_many' => ':count picked record was not restored: its language is taken, or your role may not edit it.|:count picked records were not restored: their languages are taken, or your role may not edit them.',
        'restore_taken' => 'This record cannot be restored: another of its translations now has its language. Unlink one of them first.',
        'empty' => 'Empty the trash',
        'empty_title' => 'Empty the trash?',
        'empty_confirm' => ':count record in the trash will be deleted for good. This cannot be undone.|All :count records in the trash will be deleted for good. This cannot be undone.',
        'empty_state' => [
            'title' => 'The trash is empty',
            'description' => 'A deleted record stays here for :count day, then it is deleted for good.|A deleted record stays here for :count days, then it is deleted for good.',
        ],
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
        'empty_language' => 'No :items in :language yet.',
        'create_first' => 'Create one',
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
        'value_yes' => 'Yes',
        'value_no' => 'No',
    ],

    'usage' => [
        'record' => ':type: :title',
    ],
];
