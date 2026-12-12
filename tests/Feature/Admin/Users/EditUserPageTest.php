<?php

use App\Models\User;
use Hata\Models\Role;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function userEditForm(User $user): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id]);
}

test('it returns 403 without the users.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());
    $user = User::factory()->create();

    $this->get(route('admin.users.edit', $user))->assertForbidden();
});

test('it is displayed with the users.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.edit'])->create());
    $user = User::factory()->create();

    $this->get(route('admin.users.edit', $user))->assertOk()->assertSee($user->email);
});

test('it returns 403 when a non super admin opens a super admin', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $superAdmin = User::factory()->withRole('super-admin')->create();

    $this->get(route('admin.users.edit', $superAdmin))->assertForbidden();
});

test('a missing user is a 404', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());

    $this->get(route('admin.users.edit', 999999))->assertNotFound();
});

test('it updates a user without changing the password', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $user = User::factory()->withRole('author')->create(['password' => 'old-password']);

    userEditForm($user)
        ->assertSet('data.name', $user->name)
        ->assertSet('data.password', null)
        ->set('data.name', 'Updated Name')
        ->set('data.email', 'UPDATED@Example.com')
        ->set('data.roles', [(string) Role::findByName('editor')->id])
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->name)->toBe('Updated Name')
        ->and($user->email)->toBe('updated@example.com')
        ->and(Hash::check('old-password', $user->password))->toBeTrue()
        ->and($user->roles->pluck('name')->all())->toBe(['editor']);
});

test('it updates the password when one is entered', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $user = User::factory()->create();

    userEditForm($user)
        ->set('data.password', 'brand-new-password')
        ->set('data.password_confirmation', 'brand-new-password')
        ->call('save')
        ->assertHasNoErrors();

    expect(Hash::check('brand-new-password', $user->fresh()->password))->toBeTrue();
});

test('a password that is not confirmed is refused', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $user = User::factory()->create(['password' => 'old-password']);

    userEditForm($user)
        ->set('data.password', 'brand-new-password')
        ->set('data.password_confirmation', 'other')
        ->call('save')
        ->assertHasErrors(['data.password']);

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

test('the email verification is shown on edit and never changed there', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $user = User::factory()->unverified()->create();

    userEditForm($user)
        ->assertSet('data.email_verified_at', false)
        ->set('data.email_verified_at', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->email_verified_at)->toBeNull();
});

test('the roles block is locked on the own account and roles stay unchanged', function () {
    $actor = User::factory()->withRole('admin')->create();
    $this->actingAs($actor);

    userEditForm($actor)
        ->assertSee(__('hata::users.form.own_roles_locked'))
        ->set('data.roles', [(string) Role::findByName('author')->id])
        ->set('data.name', 'Self Renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($actor->fresh()->name)->toBe('Self Renamed')
        ->and($actor->fresh()->roles->pluck('name')->all())->toBe(['admin']);
});

test('it deletes the user from the edit page', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $user = User::factory()->create();

    userEditForm($user)
        ->call('confirmDelete')
        ->call('delete')
        ->assertRedirect(route('admin.users.index'));

    $this->assertModelMissing($user);
});

test('the delete button is hidden on the own account', function () {
    $actor = User::factory()->withRole('admin')->create();
    $this->actingAs($actor);

    userEditForm($actor)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->call('confirmDelete')
        ->assertForbidden();
});
