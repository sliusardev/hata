<?php

use Hata\Enums\SystemRole;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;

test('it loads the permissions from the configuration, the content types, the resources and the pages', function () {
    expect(app(PermissionRegistry::class)->groups())->toBe([
        'admin' => ['admin.access'],
        'users' => ['users.view', 'users.create', 'users.edit', 'users.delete', 'users.impersonate'],
        'roles' => ['roles.view', 'roles.create', 'roles.edit', 'roles.delete'],
        'media' => ['media.view', 'media.upload', 'media.edit', 'media.delete'],
        'forms' => ['forms.view', 'forms.create', 'forms.edit', 'forms.delete'],
        'form-messages' => ['form-messages.view', 'form-messages.edit', 'form-messages.delete', 'form-messages.export'],
        'payments' => ['payments.view', 'payments.manage'],
        'payment-gateways' => ['payment-gateways.view', 'payment-gateways.create', 'payment-gateways.edit', 'payment-gateways.delete'],
        'channels' => ['channels.view', 'channels.create', 'channels.edit', 'channels.delete'],
        'outgoing-messages' => ['outgoing-messages.view', 'outgoing-messages.edit'],
        'redirects' => ['redirects.view', 'redirects.create', 'redirects.edit', 'redirects.delete'],
        'settings' => ['settings.edit'],
        'features' => ['features.view', 'features.edit'],
        'security' => ['security.view', 'security.manage'],
        'maintenance' => ['maintenance.run'],
        'themes' => ['themes.manage'],
        'pages' => ['pages.view', 'pages.create', 'pages.edit', 'pages.delete'],
        'makers' => ['makers.view', 'makers.create', 'makers.edit', 'makers.delete'],
        'machines' => ['machines.view', 'machines.create', 'machines.edit', 'machines.delete'],
        'offices' => ['offices.view'],
        'reports' => ['reports.view'],
        'company' => ['company.view'],
        'own-view-form' => ['own-view-form.view'],
    ]);
});

test('registering an existing group merges its actions', function () {
    $registry = (new PermissionRegistry)->register('pages', ['view'])->register('pages', ['view', 'edit']);

    expect($registry->all())->toBe(['pages.view', 'pages.edit']);
});

test('it rejects permission names outside the resource.action format', function () {
    (new PermissionRegistry)->register('Pages', ['view all']);
})->throws(InvalidArgumentException::class);

test('every registered permission and group has a label in every language', function () {
    $types = app(ContentTypes::class);

    // the kit's whole default list (content and block types), whatever the suite pins
    foreach ((require dirname(__DIR__, 4).'/config/hata.php')['content']['types'] as $class) {
        $type = new $class;

        if ($types->find($type->key()) === null) {
            $types->register($type);
        }
    }

    $registry = app(PermissionRegistry::class);

    foreach (array_keys(config('hata.panel.interface_locales')) as $locale) {
        foreach (Arr::except($registry->groups(), ['products']) as $group => $permissions) {
            expect(Lang::hasForLocale($registry->groupLabelKey($group), $locale))->toBeTrue("{$registry->groupLabelKey($group)} missing in {$locale}");

            foreach ($permissions as $permission) {
                expect(Lang::hasForLocale($registry->permissionLabelKey($permission), $locale))->toBeTrue("{$registry->permissionLabelKey($permission)} missing in {$locale}");
            }
        }
    }
});

test('every system role has a translated name in every language', function () {
    foreach (array_keys(config('hata.panel.interface_locales')) as $locale) {
        foreach (SystemRole::cases() as $role) {
            expect(Lang::hasForLocale("hata::roles.names.{$role->value}", $locale))->toBeTrue("hata::roles.names.{$role->value} missing in {$locale}");
        }
    }
});

it('labels a permission from its registering owner', function () {
    trans()->addLines([
        'permissions.groups.shop' => 'Shop',
        'permissions.items.shop.view' => 'View orders',
    ], 'en', 'shop');

    $registry = (new PermissionRegistry)
        ->registerMany(['users' => ['view']], 'hata::permissions')
        ->register('shop', ['view'], 'shop::permissions');

    expect($registry->groupLabel('shop'))->toBe('Shop')
        ->and($registry->permissionLabel('shop.view'))->toBe('View orders')
        ->and($registry->permissionLabel('users.view'))->toBe(__('hata::permissions.items.users.view'))
        ->and($registry->permissionLabel('users.view'))->not->toBe('hata::permissions.items.users.view');
});

it('keeps the first owner\'s prefix for a group and gives an added permission its own', function () {
    trans()->addLines(['permissions.items.users.export' => 'Export users'], 'en', 'shop');

    $registry = (new PermissionRegistry)
        ->register('users', ['view'], 'hata::permissions')
        ->register('users', ['export'], 'shop::permissions');

    expect($registry->groupLabelKey('users'))->toBe('hata::permissions.groups.users')
        ->and($registry->permissionLabelKey('users.view'))->toBe('hata::permissions.items.users.view')
        ->and($registry->permissionLabelKey('users.export'))->toBe('shop::permissions.items.users.export');
});

it('falls back to the site\'s own permissions labels when the owner has none', function () {
    trans()->addLines(['hata_permissions.groups.blog' => 'Blog', 'hata_permissions.items.blog.view' => 'View blog'], 'en');

    $registry = (new PermissionRegistry)->registerMany(['blog' => ['view']], 'hata::permissions');

    expect($registry->groupLabel('blog'))->toBe('Blog')
        ->and($registry->permissionLabel('blog.view'))->toBe('View blog');
});
