<?php

use App\Models\User;
use Hata\Models\Role;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function rolesList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'roles']);
}

test('guests are redirected to the login page', function () {
    $this->get(route('admin.roles.index'))->assertRedirect(route('login'));
});

test('the roles pages keep their addresses and names', function () {
    $editor = Role::findByName('editor');

    expect(route('admin.roles.index', absolute: false))->toBe('/admin/roles')
        ->and(route('admin.roles.create', absolute: false))->toBe('/admin/roles/create')
        ->and(route('admin.roles.edit', $editor, absolute: false))->toBe("/admin/roles/{$editor->id}/edit");
});

test('it returns 403 without the roles.view permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());

    $this->get(route('admin.roles.index'))->assertForbidden();
});

test('it lists roles with translated names, the System badge, user and permission counts', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view'])->create());
    User::factory()->count(2)->withRole('editor')->create();
    Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);

    $this->get(route('admin.roles.index'))
        ->assertOk()
        ->assertSee(__('hata::roles.names.editor'))
        ->assertSee('Moderator')
        ->assertSee('moderator')
        ->assertSee(__('hata::roles.system'))
        ->assertSee(__('hata::roles.all_permissions'));

    $records = rolesList()->instance()->records->getCollection()->keyBy('name');

    expect($records['editor']->users_count)->toBe(2)
        ->and($records['admin']->permissions_count)->toBe(Role::findByName('admin')->permissions()->count());
});

test('a list of many roles runs a fixed number of queries', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view', 'roles.edit', 'roles.delete'])->create());
    rolesList();

    DB::flushQueryLog();
    DB::enableQueryLog();
    rolesList();
    $few = count(DB::getQueryLog());
    DB::disableQueryLog();

    foreach (range(1, 8) as $index) {
        Role::create(['name' => "custom-{$index}", 'guard_name' => 'web'])->givePermissionTo('users.view');
    }

    // the permission cache, cleared by the new roles, is read again once
    rolesList();

    DB::flushQueryLog();
    DB::enableQueryLog();
    rolesList();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($few);
});

test('the navigation shows roles only with the roles.view permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view'])->create());
    $this->get(route('admin.dashboard'))->assertSee('href="'.route('admin.roles.index', absolute: false).'"', false);

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(route('admin.dashboard'))->assertDontSee('href="'.route('admin.roles.index', absolute: false).'"', false);
});

test('the role name links to the role page; Edit where the actor may edit it, else View', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view', 'roles.edit'])->create());
    $editor = Role::findByName('editor');
    $superAdmin = Role::findByName('super-admin');

    rolesList()
        ->assertSeeHtml('href="'.route('admin.roles.edit', $editor).'"')
        ->assertSeeHtml('data-test="row-action-edit-'.$editor->id.'"')
        ->assertSeeHtml('data-test="row-action-show-'.$superAdmin->id.'"')
        ->assertDontSeeHtml('data-test="row-action-edit-'.$superAdmin->id.'"');

    $this->actingAs(User::factory()->withPermissions(['admin.access', 'roles.view'])->create());

    rolesList()
        ->assertSeeHtml('data-test="row-action-show-'.$editor->id.'"')
        ->assertDontSeeHtml('data-test="row-action-edit-'.$editor->id.'"');
});

test('Delete is offered only for custom roles', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $custom = Role::create(['name' => 'moderator', 'guard_name' => 'web']);

    rolesList()
        ->assertSeeHtml('data-test="row-action-delete-'.$custom->id.'"')
        ->assertDontSeeHtml('data-test="row-action-delete-'.Role::findByName('editor')->id.'"')
        ->assertDontSeeHtml('data-test="row-action-delete-'.Role::findByName('super-admin')->id.'"');
});

test('it deletes an unused custom role from the list', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $custom = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);

    rolesList()
        ->call('confirmRowAction', 'delete', $custom->id)
        ->assertSee(__('hata::resources.actions.delete_confirm', ['title' => 'Moderator']))
        ->assertSeeHtml('wire:click="deleteRecord(')
        ->call('deleteRecord', $custom->id)
        ->assertDispatched('toast-show');

    $this->assertModelMissing($custom);
});

test('the delete dialog of a role in use says how many users have it, offers no confirm, and a forged delete is refused', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $custom = Role::create(['name' => 'moderator', 'label' => 'Moderator', 'guard_name' => 'web']);
    User::factory()->count(3)->withRole('moderator')->create();
    $reason = __('hata::roles.delete.in_use', ['name' => 'Moderator', 'users' => trans_choice('hata::users.count', 3)]);

    rolesList()
        ->call('confirmRowAction', 'delete', $custom->id)
        ->assertSee($reason)
        ->assertDontSeeHtml('wire:click="deleteRecord(')
        ->call('deleteRecord', $custom->id)
        ->assertDispatched('toast-show');

    $this->assertModelExists($custom);
});

test('a forged delete of a system role is refused', function () {
    $this->actingAs(User::factory()->withRole('super-admin')->create());
    $editor = Role::findByName('editor');

    rolesList()->call('deleteRecord', $editor->id)->assertForbidden();

    $this->assertModelExists($editor);
});
