<?php

use App\Models\User;
use Hata\Models\SignUp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]);
    seedRolesAndPermissions();
});

/**
 * The snapshot of the first component on the page whose snapshot holds the text.
 */
function accountSnapshot(string $html, string $holding): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $found);

    return collect($found[1])->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
        ->firstOrFail(fn (string $snapshot): bool => str_contains($snapshot, $holding));
}

/**
 * Livewire's update request as a browser sends it, through the route and its middleware.
 *
 * @param  array<string, mixed>  $updates
 */
function accountUpdate(string $snapshot, string $method, array $updates = []): TestResponse
{
    return test()->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => (object) $updates, 'calls' => [['method' => $method, 'params' => [], 'metadata' => (object) []]]]],
    ]);
}

function userWithTwoFactor(): User
{
    $user = User::factory()->create();
    $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['old-code'])), 'two_factor_confirmed_at' => now()])->save();

    return $user;
}

function signInThroughTheForm(User $user): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
    test()->get(route('account.profile'))->assertOk();
}

it('signs a session out once the password was changed elsewhere', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    signInThroughTheForm($user);

    $user->update(['password' => 'another-password']);
    app('auth')->forgetGuards();

    $this->get(route('account.profile'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('stops the updates of a page left open once the password was changed elsewhere', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    signInThroughTheForm($user);
    $snapshot = accountSnapshot($this->get(route('account.profile'))->getContent(), 'savedEmail');

    $user->update(['password' => 'another-password']);
    app('auth')->forgetGuards();

    accountUpdate($snapshot, 'save', ['data.name' => 'Thief'])->assertUnauthorized();
    expect($user->fresh()->name)->not->toBe('Thief');
});

it('keeps the session in which the password was changed', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    signInThroughTheForm($user);
    session(['auth.password_confirmed_at' => time()]);
    $snapshot = accountSnapshot($this->get(route('account.security'))->assertOk()->getContent(), 'twoFactorEnabled');

    accountUpdate($snapshot, 'save', ['data.current_password' => 'password', 'data.password' => 'New-password-1', 'data.password_confirmation' => 'New-password-1'])->assertOk();
    expect(Hash::check('New-password-1', $user->fresh()->password))->toBeTrue();
    app('auth')->forgetGuards();

    $this->get(route('account.profile'))->assertOk();
});

it('asks for the password confirmation on the updates of the Security page too', function (string $holding, string $method) {
    $attacker = userWithTwoFactor();
    $victim = userWithTwoFactor();
    $html = $this->actingAs($attacker)->withSession(['auth.password_confirmed_at' => time()])->get(route('account.security'))->assertOk()->getContent();
    $snapshot = accountSnapshot($html, $holding);

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($victim);
    $before = $victim->fresh()->only(['two_factor_secret', 'two_factor_recovery_codes']);

    $response = accountUpdate($snapshot, $method);

    expect($response->isSuccessful())->toBeFalse()
        ->and($victim->fresh()->only(['two_factor_secret', 'two_factor_recovery_codes']))->toBe($before);

    // confirmed, the same call works
    $this->withSession(['auth.password_confirmed_at' => time()]);
    accountUpdate($snapshot, $method)->assertOk();
    expect($victim->fresh()->only(['two_factor_secret', 'two_factor_recovery_codes']))->not->toBe($before);
})->with([
    'two-factor off' => ['twoFactorEnabled', 'disable'],
    'new recovery codes' => ['recoveryCodes', 'regenerateRecoveryCodes'],
]);

it('stops the updates of a page left open once the address waits to be confirmed', function () {
    $user = User::factory()->create(['password' => Hash::make('password')]);
    SignUp::query()->create(['user_id' => $user->id, 'must_confirm' => true]);
    signInThroughTheForm($user);
    $snapshot = accountSnapshot($this->get(route('account.profile'))->getContent(), 'savedEmail');

    $user->forceFill(['email_verified_at' => null])->save();
    app('auth')->forgetGuards();

    expect(accountUpdate($snapshot, 'save', ['data.name' => 'Stranger'])->isSuccessful())->toBeFalse()
        ->and($user->fresh()->name)->not->toBe('Stranger');
});
