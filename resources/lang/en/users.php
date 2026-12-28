<?php

return [

    'label' => 'User',

    'count' => ':count user|:count users',

    'index' => [
        'title' => 'Users',
        'filter_by_role' => 'Filter by role',
        'columns' => [
            'user' => 'User',
            'email' => 'Email',
            'roles' => 'Roles',
            'locale' => 'Language',
            'created_at' => 'Created',
        ],
        'no_roles' => 'No roles',
        'you' => 'You',
    ],

    'form' => [
        'account' => 'Account',
        'name' => 'Name',
        'email' => 'Email',
        'password' => 'Password',
        'password_keep' => 'When editing, leave it blank to keep the current password.',
        'locale' => 'Interface language',
        'locale_default' => 'Site default',
        'roles' => 'Roles',
        'roles_description' => 'Roles define what the user can do in the admin panel.',
        'role_unavailable' => 'You cannot assign or remove this role.',
        'own_roles_locked' => 'You cannot change your own roles.',
        'email_verified' => 'Email verified',
        'email_verified_description' => 'Mark the email address as verified.',
        'email_verified_on' => 'Verified on :date.',
        'email_not_verified' => 'Not verified yet.',
    ],

    'errors' => [
        'cannot_delete_self' => 'You cannot delete your own account here.',
        'cannot_delete_last_super_admin' => 'The last super admin cannot be deleted.',
        'cannot_remove_last_super_admin' => 'The super admin role cannot be removed from the last super admin.',
        'cannot_manage_super_admin' => 'Only a super admin can manage super admins.',
        'cannot_change_own_roles' => 'You cannot change your own roles.',
        'cannot_assign_role' => 'You cannot assign the role ":role" because it has permissions you do not have.',
        'cannot_remove_role' => 'You cannot remove the role ":role" because it has permissions you do not have.',
        'cannot_manage_stronger' => 'This user has permissions you do not have, so you can only view them.',
    ],

    'confirm_email' => [
        'action' => 'Confirm the email',
        'heading' => 'Confirm this email by hand?',
        'description' => 'Do it when the letter never arrives and you are sure that :email belongs to this person.',
        'done' => 'The email is confirmed',
    ],

];
