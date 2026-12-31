<?php

/*
|--------------------------------------------------------------------------
| Permission Registry
|--------------------------------------------------------------------------
|
| Permissions are declared in code and synced to the database with
| `php artisan hata:permissions-sync`. Administrators can only assign them to
| roles. Names follow the "resource.action" format. Interface labels live
| in lang/{locale}/permissions.php (groups.<resource>, items.<resource>.<action>).
|
| Modules and themes can add their own groups from a service provider:
|
|     $this->app->make(PermissionRegistry::class)->register('pages', ['view', 'edit']);
|
*/

return [

    'groups' => [
        'admin' => ['access'],
        'users' => ['view', 'create', 'edit', 'delete', 'impersonate'],
        'roles' => ['view', 'create', 'edit', 'delete'],
        'media' => ['view', 'upload', 'edit', 'delete'],
        'forms' => ['view', 'create', 'edit', 'delete'],
        'form-messages' => ['view', 'edit', 'delete', 'export'],
        'payments' => ['view', 'manage'],
        'payment-gateways' => ['view', 'create', 'edit', 'delete'],
        'channels' => ['view', 'create', 'edit', 'delete'],
        'outgoing-messages' => ['view', 'edit'],
        'redirects' => ['view', 'create', 'edit', 'delete'],
        'settings' => ['edit'],
        'features' => ['view', 'edit'],
        'security' => ['view', 'manage'],
        'maintenance' => ['run'],
        'themes' => ['manage'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Permissions Of System Roles
    |--------------------------------------------------------------------------
    |
    | Granted by the RoleSeeder. The seeder only adds permissions, it never
    | removes ones an administrator assigned. "*" means every registered
    | permission. super-admin is not listed: it passes every check through
    | Gate::before.
    |
    */

    'roles' => [
        'admin' => ['*'],
        'editor' => ['admin.access', 'media.view', 'media.upload', 'media.edit', 'media.delete', 'home.view', 'home.edit', 'pages.view', 'pages.create', 'pages.edit', 'pages.delete', 'posts.view', 'posts.create', 'posts.edit', 'posts.delete', 'categories.view', 'categories.create', 'categories.edit', 'categories.delete', 'tags.view', 'tags.create', 'tags.edit', 'tags.delete', 'text.view', 'text.create', 'text.edit', 'text.delete', 'contacts.view', 'contacts.create', 'contacts.edit', 'contacts.delete', 'slider.view', 'slider.create', 'slider.edit', 'slider.delete', 'menu.view', 'menu.create', 'menu.edit', 'menu.delete'],
        'author' => ['admin.access'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reserved Permissions
    |--------------------------------------------------------------------------
    |
    | Permissions that "*" above does not grant. They reach a role only when a
    | super admin ticks them in the role's matrix on purpose. maintenance.run
    | runs migrations and seeders, and security.* shows the visitors' addresses
    | and can stop the whole site's mail, and users.impersonate signs in as somebody else, so no role gets them by default.
    |
    */

    'reserved' => ['maintenance.run', 'security.view', 'security.manage', 'users.impersonate'],

];
