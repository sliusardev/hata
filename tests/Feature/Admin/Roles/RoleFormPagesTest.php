<?php

use App\Models\User;
use Hata\Models\Role;
use Hata\Support\Permissions\PermissionRegistry;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function roleCreateForm(): Testable
{
    return Livewire::test('hata::admin.resources.create', ['resource' => 'roles']);
}

function roleEditForm(Role $role): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'roles', 'record' => $role->id]);
}

/**
 * The index of a permission group among the matrix's groups (the registry's order).
 */
function permissionGroupIndex(string $group): int
{
    return (int) array_search($group, array_keys(app(PermissionRegistry::class)->groups()), true);
}

describe('create', function () {
    test('it returns 403 without the roles.create permission', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view'])->create());

        $this->get(route('admin.roles.create'))->assertForbidden();
    });

    test('it is displayed with the roles.create permission, the matrix grouped', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.create'])->create());

        $this->get(route('admin.roles.create'))
            ->assertOk()
            ->assertSee(__('hata::permissions.groups.users'))
            ->assertSee(__('hata::roles.form.name_placeholder'));
    });

    test('it makes the technical name from the label when left empty, transliterated', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());

        roleCreateForm()
            ->set('data.label', 'Головний редактор')
            ->call('save')
            ->assertHasNoErrors();

        expect(Role::where('name', 'golovnii-redaktor')->value('label'))->toBe('Головний редактор');
    });

    test('a typed technical name is kept', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());

        roleCreateForm()->set('data.label', 'Chief editor')->set('data.name', 'chief')->call('save')->assertHasNoErrors();

        expect(Role::where('name', 'chief')->exists())->toBeTrue();
    });

    test('a name made from the label that is taken or empty is an error on the technical name', function (string $label) {
        $this->actingAs(User::factory()->withRole('admin')->create());

        roleCreateForm()->set('data.label', $label)->call('save')->assertHasErrors('data.name');
    })->with(['Editor', '!!!']);

    test('it creates a role, opens it and shows a message', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());

        $form = roleCreateForm()
            ->set('data.label', 'Moderator')
            ->set('data.permissions', ['admin.access', 'users.view'])
            ->call('save')
            ->assertHasNoErrors();

        $role = Role::findByName('moderator');
        $form->assertRedirect(route('admin.roles.edit', $role));

        expect($role->label)->toBe('Moderator')
            ->and($role->is_system)->toBeFalse()
            ->and($role->permissions->pluck('name')->sort()->values()->all())->toBe(['admin.access', 'users.view']);
    });

    test('it validates the technical name', function (string $name) {
        $this->actingAs(User::factory()->withRole('admin')->create());

        roleCreateForm()
            ->set('data.label', 'Something')
            ->set('data.name', $name)
            ->call('save')
            ->assertHasErrors('data.name');
    })->with(['Upper-Case', 'with space', 'editor', 'trailing-', 'кирилиця']);

    test('it requires a label', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());

        roleCreateForm()
            ->set('data.name', 'valid-name')
            ->call('save')
            ->assertHasErrors('data.label');
    });

    test('select all and clear all touch only the permissions the actor may grant', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.create', 'users.view'])->create());
        $users = permissionGroupIndex('users');

        roleCreateForm()
            ->call('toggleCheckboxListOptions', 'permissions', true, $users)
            ->assertSet('data.permissions', ['users.view'])
            ->call('toggleCheckboxListOptions', 'permissions', false, $users)
            ->assertSet('data.permissions', [])
            ->assertSee(__('hata::roles.form.permission_unavailable'));
    });

    test('a forged permission the actor may not grant is not given', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.create', 'users.view'])->create());

        roleCreateForm()
            ->set('data.label', 'Sneaky')
            ->set('data.permissions', ['users.view', 'users.delete'])
            ->call('save')
            ->assertHasNoErrors();

        expect(Role::findByName('sneaky')->permissions->pluck('name')->all())->toBe(['users.view']);
    });
});

describe('edit', function () {
    test('it returns 403 without roles.view or roles.edit', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

        $this->get(route('admin.roles.edit', Role::findByName('editor')))->assertForbidden();
    });

    test('it opens in view mode with roles.view only, and a forged save is refused', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view'])->create());
        $editor = Role::findByName('editor');
        $before = $editor->permissions->pluck('name')->sort()->values()->all();

        roleEditForm($editor)
            ->assertSeeHtml('data-test="read-only-callout"')
            ->assertDontSeeHtml('data-test="save-record"')
            ->set('data.permissions', [])
            ->call('save')
            ->assertForbidden();

        expect($editor->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe($before);
    });

    test('a system role shows its fixed name, no label input, and its technical name disabled', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());

        $html = roleEditForm(Role::findByName('editor'))->assertSee(__('hata::roles.form.system_name'))->html();

        expect($html)->not->toContain('wire:model="data.label"')
            ->toMatch('~<input[^>]*wire:model="data.name"[^>]*disabled|<input[^>]*disabled[^>]*wire:model="data.name"~');
    });

    test('it updates the permissions of a system role through the group toggle', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());
        $editor = Role::findByName('editor');
        $before = $editor->permissions->pluck('name')->all();

        roleEditForm($editor)
            ->call('toggleCheckboxListOptions', 'permissions', true, permissionGroupIndex('users'))
            ->call('save')
            ->assertHasNoErrors();

        expect($editor->fresh()->permissions->pluck('name')->sort()->values()->all())
            ->toBe(collect([...$before, 'users.create', 'users.delete', 'users.edit', 'users.view'])->unique()->sort()->values()->all());
    });

    test('it renames a custom role and keeps its technical name', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());
        $role = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);

        roleEditForm($role)
            ->set('data.label', 'Senior moderator')
            ->set('data.name', 'forged')
            ->call('save')
            ->assertHasNoErrors();

        expect($role->fresh()->only('label', 'name'))->toBe(['label' => 'Senior moderator', 'name' => 'moderator']);
    });

    test('a permission the actor holds no longer keeps its state when the actor may not grant it', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view', 'roles.edit', 'users.view'])->create());
        $role = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);
        $role->givePermissionTo(['users.view', 'settings.edit']);

        // unchecking a permission the actor may not grant, and checking one, change nothing of them
        roleEditForm($role)
            ->set('data.permissions', ['users.delete'])
            ->call('save')
            ->assertHasNoErrors();

        expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['settings.edit']);
    });

    test('the super-admin role opens read-only as having every permission, and cannot be saved', function () {
        $this->actingAs(User::factory()->withRole('super-admin')->create());
        $superAdmin = Role::findByName('super-admin');

        roleEditForm($superAdmin)
            ->assertSee(__('hata::roles.form.super_admin_heading'))
            ->assertSeeHtml('data-test="read-only-callout"')
            ->assertDontSeeHtml('data-test="checkbox-list"')
            ->assertDontSeeHtml('data-test="save-record"')
            ->call('save')
            ->assertForbidden();

        expect($superAdmin->fresh()->permissions)->toBeEmpty();
    });

    test('it deletes an unused custom role from the edit page', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());
        $role = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);

        roleEditForm($role)
            ->mountAction('delete')
            ->assertSeeHtml('data-test="action-modal-submit"')
            ->callAction('delete')
            ->assertRedirect(route('admin.roles.index'));

        $this->assertModelMissing($role);
    });

    test('the edit page\'s delete dialog of a role in use gives the reason and no confirm', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());
        $role = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);
        User::factory()->withRole('moderator')->create();

        roleEditForm($role)
            ->mountAction('delete')
            ->assertSee(__('hata::roles.delete.in_use', ['name' => 'Moderator', 'users' => trans_choice('hata::users.count', 1)]))
            ->assertDontSeeHtml('data-test="action-modal-submit"')
            ->callMountedAction()
            ->assertForbidden();

        $this->assertModelExists($role);
    });

    test('a system role offers no Delete', function () {
        $this->actingAs(User::factory()->withRole('super-admin')->create());

        roleEditForm(Role::findByName('editor'))
            ->assertDontSeeHtml('data-test="delete-record"')
            ->mountAction('delete')
            ->assertForbidden();
    });
});
