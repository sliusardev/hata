<?php

use App\Models\User;
use Hata\Livewire\Account\SecurityPage;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;
use Livewire\Livewire;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);
    Features::passkeys([
        'confirmPassword' => true,
    ]);
});

test('security settings page can be rendered', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('account.security'));

    $response->assertOk();

    $response->assertSee('Passkeys');
    $response->assertSee('No passkeys yet');
    $response->assertSee('Two-factor authentication');
    $response->assertSee('Enable 2FA');
});

test('security settings page requires password confirmation when enabled', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('account.security'));

    $response->assertRedirect(route('password.confirm'));
});

test('security settings page renders without two factor when feature is disabled', function () {
    config(['fortify.features' => []]);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('account.security'))
        ->assertOk()
        ->assertSee('Update password')
        ->assertDontSee('Manage your passkeys for passwordless sign-in')
        ->assertDontSee('Add a passkey to sign in without a password')
        ->assertDontSee('Two-factor authentication');
});

test('two factor authentication disabled when confirmation abandoned between requests', function () {
    $user = User::factory()->create();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => null,
    ])->save();

    $this->actingAs($user);

    $component = Livewire::test(SecurityPage::class);

    $component->assertSet('twoFactorEnabled', false);

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
    ]);
});

test('password can be updated', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test(SecurityPage::class)
        ->set('data.current_password', 'password')
        ->set('data.password', 'new-password')
        ->set('data.password_confirmation', 'new-password')
        ->call('save');

    $response->assertHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test(SecurityPage::class)
        ->set('data.current_password', 'wrong-password')
        ->set('data.password', 'new-password')
        ->set('data.password_confirmation', 'new-password')
        ->call('save');

    $response->assertHasErrors(['data.current_password']);
});

test('the password fields are emptied after a failed and after a successful change', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);

    $this->actingAs($user);

    Livewire::test(SecurityPage::class)
        ->set('data.current_password', 'wrong-password')
        ->set('data.password', 'new-password')
        ->set('data.password_confirmation', 'new-password')
        ->call('save')
        ->assertHasErrors(['data.current_password'])
        ->assertSet('data.current_password', '')
        ->assertSet('data.password', '')
        ->assertSet('data.password_confirmation', '')
        ->set('data.current_password', 'password')
        ->set('data.password', 'new-password')
        ->set('data.password_confirmation', 'new-password')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.password', '');
});

test('the new password must be typed twice', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);

    $this->actingAs($user);

    Livewire::test(SecurityPage::class)
        ->set('data.current_password', 'password')
        ->set('data.password', 'new-password')
        ->set('data.password_confirmation', 'other-password')
        ->call('save')
        ->assertHasErrors(['data.password']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('the passkey well-known endpoints point at the security page', function () {
    $this->get(route('well-known.passkeys'))->assertOk()->assertExactJson([
        'enroll' => route('account.security'),
        'manage' => route('account.security'),
    ]);
});

test('the appearance page is open to every signed-in user and has no form', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('account.appearance'))->assertOk()
        ->assertSee('data-test="appearance-choice"', false)
        ->assertDontSee('id="page-form"', false);
});

test('the current password is filled by the browser as the current one, the new one with the site\'s rules', function () {
    $this->actingAs(User::factory()->create());

    $html = Livewire::test(SecurityPage::class)->html();

    expect($html)->toMatch('/wire:model="data.current_password"[^>]*autocomplete="current-password"|autocomplete="current-password"[^>]*wire:model="data.current_password"/')
        ->toContain('autocomplete="new-password"')
        ->toContain('passwordrules=');
});
