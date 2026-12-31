<?php

use Hata\Support\Permissions\PermissionRegistry;
use Spatie\Permission\Models\Permission;

test('it creates every registered permission', function () {
    $this->artisan('hata:permissions-sync')->assertSuccessful();

    expect(Permission::pluck('name')->sort()->values()->all())->toBe([
        'admin.access',
        'channels.create',
        'channels.delete',
        'channels.edit',
        'channels.view',
        'company.view',
        'features.edit',
        'features.view',
        'form-messages.delete',
        'form-messages.edit',
        'form-messages.export',
        'form-messages.view',
        'forms.create',
        'forms.delete',
        'forms.edit',
        'forms.view',
        'machines.create',
        'machines.delete',
        'machines.edit',
        'machines.view',
        'maintenance.run',
        'makers.create',
        'makers.delete',
        'makers.edit',
        'makers.view',
        'media.delete',
        'media.edit',
        'media.upload',
        'media.view',
        'offices.view',
        'outgoing-messages.edit',
        'outgoing-messages.view',
        'own-view-form.view',
        'pages.create',
        'pages.delete',
        'pages.edit',
        'pages.view',
        'payment-gateways.create',
        'payment-gateways.delete',
        'payment-gateways.edit',
        'payment-gateways.view',
        'payments.manage',
        'payments.view',
        'redirects.create',
        'redirects.delete',
        'redirects.edit',
        'redirects.view',
        'reports.view',
        'roles.create',
        'roles.delete',
        'roles.edit',
        'roles.view',
        'security.manage',
        'security.view',
        'settings.edit',
        'themes.manage',
        'users.create',
        'users.delete',
        'users.edit',
        'users.impersonate',
        'users.view',
    ]);
});

test('running it again does not duplicate permissions', function () {
    $this->artisan('hata:permissions-sync');

    $this->artisan('hata:permissions-sync')->assertSuccessful();

    expect(Permission::count())->toBe(61);
});

test('it creates permissions registered by modules', function () {
    app(PermissionRegistry::class)->register('pages', ['view', 'edit']);

    $this->artisan('hata:permissions-sync')->assertSuccessful();

    $this->assertDatabaseHas('permissions', ['name' => 'pages.view', 'guard_name' => 'web']);
    $this->assertDatabaseHas('permissions', ['name' => 'pages.edit', 'guard_name' => 'web']);
});

test('it lists permissions that are no longer registered without deleting them', function () {
    Permission::create(['name' => 'legacy.view', 'guard_name' => 'web']);

    $this->artisan('hata:permissions-sync')
        ->expectsOutputToContain('legacy.view')
        ->assertSuccessful();

    $this->assertDatabaseHas('permissions', ['name' => 'legacy.view']);
});

test('it deletes permissions that are no longer registered with --prune', function () {
    Permission::create(['name' => 'legacy.view', 'guard_name' => 'web']);

    $this->artisan('hata:permissions-sync', ['--prune' => true])->assertSuccessful();

    $this->assertDatabaseMissing('permissions', ['name' => 'legacy.view']);
    $this->assertDatabaseHas('permissions', ['name' => 'users.view']);
});
