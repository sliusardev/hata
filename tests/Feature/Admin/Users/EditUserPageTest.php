<?php

use App\Models\User;
use Hata\Actions\Users\SyncUserRoles;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(fn () => seedRolesAndPermissions());

function userEditForm(User $user): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'users', 'record' => $user->id]);
}

test('it opens read-only with users.view but not users.edit, and a forged save is refused', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view'])->create());
    $user = User::factory()->create(['name' => 'Kept']);

    $this->get(route('admin.users.edit', $user))->assertOk()->assertSeeHtml('data-test="read-only-callout"');

    userEditForm($user)->set('data.name', 'Forged')->call('save')->assertForbidden();

    expect($user->fresh()->name)->toBe('Kept');
});

test('it returns 403 without users.view and users.edit', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.create'])->create());

    $this->get(route('admin.users.edit', User::factory()->create()))->assertForbidden();
});

test('it is displayed with the users.edit permission', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.edit'])->create());
    $user = User::factory()->create();

    $this->get(route('admin.users.edit', $user))->assertOk()->assertSee($user->email)->assertDontSeeHtml('data-test="read-only-callout"');
});

test('a non super admin sees a super admin read-only, and a forged save or delete is refused', function () {
    $this->actingAs(User::factory()->withRole('admin')->create());
    $superAdmin = User::factory()->withRole('super-admin')->create(['name' => 'Boss']);

    $this->get(route('admin.users.edit', $superAdmin))->assertOk()->assertSeeHtml('data-test="read-only-callout"');

    userEditForm($superAdmin)->set('data.name', 'Forged')->call('save')->assertForbidden();
    userEditForm($superAdmin)->mountAction('delete')->assertForbidden();

    expect($superAdmin->fresh()->name)->toBe('Boss');
});

describe('a user stronger than the actor (rule 8)', function () {
    test('is shown read-only, with View instead of Edit and no Delete in the list', function () {
        $actor = User::factory()->withPermissions(['admin.access', 'users.view', 'users.edit', 'users.delete'])->create();
        $this->actingAs($actor);
        $stronger = User::factory()->withPermissions(['admin.access', 'settings.edit'])->create(['name' => 'Strong']);
        $weaker = User::factory()->withPermissions(['admin.access', 'users.view'])->create();

        Livewire::test('hata::admin.resources.index', ['resource' => 'users'])
            ->assertSeeHtml('data-test="row-action-view-'.$stronger->id.'"')
            ->assertDontSeeHtml('data-test="row-action-edit-'.$stronger->id.'"')
            ->assertDontSeeHtml('data-test="row-action-delete-'.$stronger->id.'"')
            ->assertSeeHtml('data-test="row-action-edit-'.$weaker->id.'"')
            ->assertSeeHtml('data-test="row-action-delete-'.$weaker->id.'"')
            ->assertDontSeeHtml('data-test="row-action-view-'.$weaker->id.'"');

        $this->get(route('admin.users.edit', $stronger))->assertOk()->assertSeeHtml('data-test="read-only-callout"');
    });

    test('a forged save or delete is refused', function () {
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'users.view', 'users.edit', 'users.delete'])->create());
        $stronger = User::factory()->withRole('editor')->create(['name' => 'Strong']);

        userEditForm($stronger)->set('data.name', 'Forged')->call('save')->assertForbidden();
        userEditForm($stronger)->mountAction('delete')->assertForbidden();
        Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->callAction('delete', record: $stronger->id)->assertForbidden();

        expect($stronger->fresh())->not->toBeNull()->and($stronger->fresh()->name)->toBe('Strong');
    });

    test('a user with the same permissions or fewer stays editable', function () {
        $this->actingAs(User::factory()->withRole('admin')->create());
        $equal = User::factory()->withRole('admin')->create(['name' => 'Peer']);

        userEditForm($equal)->set('data.name', 'Renamed')->call('save')->assertHasNoErrors();

        expect($equal->fresh()->name)->toBe('Renamed');
    });

    test('removing a role the actor could not assign is refused', function () {
        $actor = User::factory()->withPermissions(['admin.access', 'users.view', 'users.edit'])->create();
        $user = User::factory()->withRole('editor')->create();

        expect(fn () => app(SyncUserRoles::class)->handle($actor, $user, []))
            ->toThrow(ProtectedActionException::class, __('hata::users.errors.cannot_remove_role', ['role' => Role::findByName('editor')->displayName()]));

        expect($user->fresh()->roles->pluck('name')->all())->toBe(['editor']);
    });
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
        ->assertSee(__('hata::users.form.email_not_verified'))
        ->assertDontSeeHtml('wire:model="data.email_verified_at"')
        ->set('data.email_verified_at', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->email_verified_at)->toBeNull();

    $user->forceFill(['email_verified_at' => '2026-03-05 10:00:00'])->save();

    userEditForm($user)->assertSee(__('hata::users.form.email_verified_on', ['date' => Date::parse('2026-03-05 10:00:00')->tz((string) config('hata.panel.timezone'))->isoFormat('LL')]));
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
        ->mountAction('delete')
        ->callAction('delete')
        ->assertRedirect(route('admin.users.index'));

    $this->assertModelMissing($user);
});

test('the delete button is hidden on the own account', function () {
    $actor = User::factory()->withRole('admin')->create();
    $this->actingAs($actor);

    userEditForm($actor)
        ->assertDontSeeHtml('data-test="delete-record"')
        ->mountAction('delete')
        ->assertForbidden();
});
