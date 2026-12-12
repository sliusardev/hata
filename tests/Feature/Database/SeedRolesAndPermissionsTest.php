<?php

use Hata\Models\Role;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/**
 * What the seed left: every permission, and every role with its flag and its permissions.
 *
 * @return array<string, mixed>
 */
function seededRolesAndPermissions(): array
{
    return [
        'permissions' => Permission::query()->orderBy('name')->get(['name', 'guard_name'])->toArray(),
        'roles' => Role::query()->with('permissions')->orderBy('name')->get()->map(fn (Role $role): array => [
            'name' => $role->name,
            'guard_name' => $role->guard_name,
            'label' => $role->label,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
        ])->all(),
    ];
}

function seedBothWays(): void
{
    DB::beginTransaction();
    seedRolesAndPermissionsThroughSeeder();
    $seeder = seededRolesAndPermissions();
    DB::rollBack();

    seedRolesAndPermissions();

    expect(seededRolesAndPermissions())->toBe($seeder)
        ->and($seeder['roles'])->not->toBeEmpty()
        ->and(Role::findByName('admin')->hasPermissionTo('users.view'))->toBeTrue();
}

test('the fast seed writes what the command and the seeder write', function () {
    seedBothWays();
});

test('the fast seed follows a registered permission and changed role defaults', function () {
    app(PermissionRegistry::class)->register('reports', ['view', 'export']);
    config([
        'hata.permissions.roles.editor' => ['reports.view', 'reports.view', 'not.registered'],
        'hata.permissions.reserved' => [...config('hata.permissions.reserved', []), 'reports.export'],
    ]);

    seedBothWays();
});

test('over existing rows the command and the seeder run themselves', function () {
    seedRolesAndPermissions();
    app(PermissionRegistry::class)->register('reports', ['view']);

    seedRolesAndPermissions();

    expect(Permission::query()->where('name', 'reports.view')->exists())->toBeTrue()
        ->and(Role::findByName('super-admin')->hasPermissionTo('reports.view'))->toBe(in_array('*', config('hata.permissions.roles.super-admin', []), true));
});
