<?php

use App\Models\User;
use Hata\Livewire\Account\ProfilePage;
use Hata\Rules\CurrentPassword;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get(route('account.profile'))->assertOk();
});

test('the account pages are the side tabs of the Account cluster, open without admin access', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('account.profile'))->assertOk()
        ->assertSee('data-tabs-vertical', false)
        ->assertSee('data-test="cluster-tab-profile"', false)
        ->assertSee('data-test="cluster-tab-language"', false)
        ->assertSee('data-test="cluster-tab-security"', false)
        ->assertSee('data-test="cluster-tab-appearance"', false)
        ->assertSee('data-test="delete-account"', false);

    expect(route('account.profile', absolute: false))->toBe('/settings/profile');
});

test('the account address redirects to the profile page', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings')->assertRedirect(route('account.profile'));
});

test('guests are sent to the login page', function () {
    $this->get(route('account.profile'))->assertRedirect(route('login'));
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(ProfilePage::class)
        ->set('data.name', 'Test User')
        ->set('data.email', 'test@example.com')
        ->set('data.current_password', 'password')
        ->call('save')
        ->assertSet('data.current_password', '')
        ->assertSet('savedEmail', 'test@example.com');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('the name and the address are validated, and nothing is saved then', function () {
    $other = User::factory()->create();
    $user = User::factory()->create(['name' => 'Old Name']);

    $this->actingAs($user);

    Livewire::test(ProfilePage::class)
        ->set('data.name', '')
        ->set('data.email', $other->email)
        ->call('save')
        ->assertHasErrors(['data.name', 'data.email']);

    expect($user->refresh()->name)->toBe('Old Name');
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(ProfilePage::class)
        ->set('data.name', 'Test User')
        ->set('data.email', $user->email)
        ->call('save');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('hata::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
    expect(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('hata::settings.delete-user-modal')
        ->set('password', 'wrong-password')
        ->call('deleteUser');

    $response->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});

test('the name and the address carry their autofill hints', function () {
    $this->actingAs(User::factory()->create());

    expect(Livewire::test(ProfilePage::class)->html())->toContain('autocomplete="name"')->toContain('autocomplete="email"');
});

test('another address needs the current password, another name does not', function (string $password) {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user);

    Livewire::test(ProfilePage::class)
        ->set('data.email', 'thief@example.com')
        ->set('data.current_password', $password)
        ->call('save')
        ->assertHasErrors(['data.current_password']);

    expect($user->refresh()->email)->toBe('old@example.com');

    Livewire::test(ProfilePage::class)->set('data.name', 'New Name')->call('save')->assertHasNoErrors();

    expect($user->refresh()->name)->toBe('New Name');
})->with(['none' => '', 'wrong' => 'wrong-password']);

test('the last super admin cannot delete their own account, one of two can', function () {
    seedRolesAndPermissions();
    $user = User::factory()->withRole('super-admin')->create();
    $this->actingAs($user);

    Livewire::test('hata::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors(['password'])
        ->assertSee(__('hata::users.errors.cannot_delete_last_super_admin'));

    expect($user->fresh())->not->toBeNull()->and(auth()->check())->toBeTrue();

    User::factory()->withRole('super-admin')->create();
    Livewire::test('hata::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();

    expect($user->fresh())->toBeNull()->and(auth()->check())->toBeFalse();
});

test('wrong passwords are limited, and the right one is refused too until the minute is over', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $dialog = Livewire::test('hata::settings.delete-user-modal');

    foreach (range(1, CurrentPassword::ATTEMPTS) as $attempt) {
        $dialog->set('password', 'wrong-'.$attempt)->call('deleteUser')->assertSee(__('validation.current_password'));
    }

    $dialog->set('password', 'password')->call('deleteUser')->assertHasErrors(['password'])->assertDontSee(__('validation.current_password'));
    expect($user->fresh())->not->toBeNull();

    $this->travel(61)->seconds();
    $dialog->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    expect($user->fresh())->toBeNull();
});
