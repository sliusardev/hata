<?php

return [

    'names' => [
        'super-admin' => 'Super admin',
        'admin' => 'Administrator',
        'editor' => 'Editor',
        'author' => 'Author',
    ],

    'label' => 'Role',
    'permissions_count' => ':count permission|:count permissions',
    'all_permissions' => 'All',
    'system' => 'System',

    'index' => [
        'title' => 'Roles',
        'columns' => [
            'name' => 'Name',
            'technical_name' => 'Technical name',
            'users' => 'Users',
            'permissions' => 'Permissions',
        ],
    ],

    'form' => [
        'details' => 'Details',
        'label' => 'Name',
        'name' => 'Technical name',
        'name_placeholder' => 'Made from the name when left empty',
        'name_description' => 'Lowercase letters, digits and dashes. It cannot be changed later.',
        'system_name' => 'This is a system role. Its name cannot be changed.',
        'permissions' => 'Permissions',
        'permissions_description' => 'Choose what users with this role can do.',
        'permission_unavailable' => 'You do not have this permission, so you cannot grant it.',
        'super_admin_heading' => 'This role has every permission',
        'super_admin_description' => 'Super admins pass every permission check, including permissions added later. The role cannot be changed.',
    ],

    'delete' => [
        'in_use' => 'The role ":name" cannot be deleted because it is assigned to users (:users). Remove it from them first.',
    ],

    'errors' => [
        'super_admin_locked' => 'The super admin role cannot be changed or deleted.',
        'cannot_delete_system' => 'System roles cannot be deleted.',
        'cannot_delete_in_use' => 'This role cannot be deleted because it is assigned to users (:users).',
        'cannot_grant_permission' => 'You cannot grant the permission ":permission" because you do not have it.',
        'name_from_label' => 'A technical name cannot be made from this name: type one.',
    ],

];
