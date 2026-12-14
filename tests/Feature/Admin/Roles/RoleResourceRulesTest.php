<?php

use App\Models\User;
use Hata\Actions\Roles\CreateRole;
use Hata\Actions\Roles\DeleteRole;
use Hata\Actions\Roles\SyncRolePermissions;
use Hata\Contracts\HataUser;
use Hata\Models\Role;
use Hata\Resources\RoleResource;
use Hata\Support\Permissions\AccessRules;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(fn () => seedRolesAndPermissions());

test('a new role takes the web guard whatever guard the model started with', function () {
    $role = new Role(['guard_name' => 'panel']);

    (new RoleResource)->beforeCreate($role, ['label' => 'Moderator', 'name' => 'moderator']);

    expect($role->guard_name)->toBe('web')
        ->and($role->is_system)->toBeFalse();

    $role = app(CreateRole::class)->handle(User::factory()->withRole('admin')->create(), ['label' => 'Moderator', 'permissions' => ['admin.access']]);

    expect($role->fresh()->guard_name)->toBe('web');
});

test('saving a role drops a permission that is no longer registered', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $stale = Permission::query()->create(['name' => 'gone.view', 'guard_name' => 'web']);
    $role = Role::query()->create(['name' => 'keeper', 'label' => 'Keeper', 'guard_name' => 'web']);
    $role->givePermissionTo(['admin.access', $stale]);

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'roles', 'record' => $role->id]);

    expect($form->get('data.permissions'))->toBe(['admin.access']);

    $form->set('data.label', 'Keeper 2')->call('save')->assertHasNoErrors();

    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['admin.access']);
});

test('changing a role\'s permissions or deleting a role forgets what the rules remembered', function () {
    $actor = User::factory()->withRole('super-admin')->create();
    $editor = User::factory()->withRole('editor')->create();
    $moderator = User::factory()->create();
    $role = app(CreateRole::class)->handle($actor, ['label' => 'Moderator', 'permissions' => ['admin.access']]);
    $moderator->assignRole($role);
    $rules = app(AccessRules::class);

    expect($rules->isStrongerThan($editor, $moderator->fresh()))->toBeFalse();

    app(SyncRolePermissions::class)->handle($actor, $role, ['admin.access', 'maintenance.run']);

    expect($rules->isStrongerThan($editor, $moderator->fresh()))->toBeTrue();

    $rules->grantableSet($editor);
    $moderator->removeRole($role);
    app(DeleteRole::class)->handle($actor, $role->fresh());

    expect((new ReflectionProperty(AccessRules::class, 'grantable'))->getValue($rules))->toBe([]);
});

test('the matrix works out the grantable permissions once per render, whatever the number of options', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.create', 'users.view'])->create());
    CountingAccessRules::$calls = 0;
    app()->instance(AccessRules::class, new CountingAccessRules);

    Livewire::test('hata::admin.resources.create', ['resource' => 'roles'])->assertOk();

    expect(CountingAccessRules::$calls)->toBe(1);
});

test('the technical name and the two counts sort the list, the name does not', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $busy = app(CreateRole::class)->handle(User::factory()->withRole('super-admin')->create(), ['label' => 'Zeta crew', 'name' => 'zeta-crew', 'permissions' => ['admin.access']]);
    User::factory()->count(3)->create()->each(fn (User $user) => $user->assignRole($busy));
    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'roles']);

    $list()->call('sortBy', 'name')->assertSeeInOrder(['admin', 'author', 'editor', 'super-admin', 'zeta-crew']);
    $list()->call('sortBy', 'users_count')->call('sortBy', 'users_count')->assertSeeInOrder(['zeta-crew', 'super-admin']);
    $list()->call('sortBy', 'permissions_count')->assertSeeInOrder(['zeta-crew', 'editor']);

    expect($list()->call('sortBy', 'label')->instance()->sortColumn())->toBe('id');
});

/**
 * The rules, counting how often the grantable permissions are worked out.
 */
class CountingAccessRules extends AccessRules
{
    public static int $calls = 0;

    public function grantablePermissions(HataUser $actor): array
    {
        self::$calls++;

        return parent::grantablePermissions($actor);
    }
}
