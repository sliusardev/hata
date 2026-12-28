<?php

use App\Models\User;
use Hata\Livewire\Account\ProfilePage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    config(['hata.panel.registration_enabled' => true, 'hata.panel.registration_confirms_email' => true]);
    Notification::fake();
});

/**
 * Every key to the account but the password.
 */
function withKeys(User $user): User
{
    $user->passkeys()->create(['name' => 'Phone', 'credential_id' => 'credential-'.$user->id, 'credential' => ['id' => 'x']]);
    $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['old-code'])), 'two_factor_confirmed_at' => now()])->save();

    return $user;
}

function resetTo(User $user, string $password = 'new-password'): TestResponse
{
    return test()->post(route('password.update'), ['token' => Password::createToken($user), 'email' => $user->email, 'password' => $password, 'password_confirmation' => $password]);
}

function keysOf(User $user): array
{
    $user = $user->fresh();

    return [$user->passkeys()->count(), $user->two_factor_secret !== null, $user->two_factor_recovery_codes !== null, $user->two_factor_confirmed_at !== null];
}

it('leaves nothing of a stranger to whoever owns the address', function () {
    // the stranger signs up with an own address, confirms it, adds keys, and changes the address to the victim's
    $this->post(route('register.store'), ['name' => 'Stranger', 'email' => 'stranger@example.com', 'password' => 'password', 'password_confirmation' => 'password']);
    $user = User::query()->sole();
    $user->markEmailAsVerified();
    withKeys($user);
    $this->actingAs($user->fresh());
    Livewire::test(ProfilePage::class)->set('data.email', 'victim@example.com')->set('data.current_password', 'password')->call('save')->assertHasNoErrors();
    $user->refresh();
    expect($user->email)->toBe('victim@example.com');

    $this->flushSession();
    Auth::logout();
    resetTo($user)->assertSessionHasNoErrors();
    expect(keysOf($user))->toBe([0, false, false, false]);

    // and the victim enters with the password alone, and confirms
    $this->post(route('login.store'), ['email' => 'victim@example.com', 'password' => 'new-password']);
    $this->assertAuthenticated();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('victim@example.com')]));
    expect($user->fresh()->hasConfirmedEmail())->toBeTrue();
});

it('does so on a site that asks nobody to confirm', function () {
    config(['hata.panel.registration_confirms_email' => false]);
    $user = withKeys(User::factory()->unverified()->create());

    resetTo($user);

    expect(keysOf($user))->toBe([0, false, false, false]);
});

it('ends the stranger\'s open session and "remember me"', function () {
    $user = User::factory()->unverified()->create(['password' => 'password']);
    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
    $this->get(route('account.profile'))->assertOk();
    $remember = collect($response->headers->getCookies())->first(fn ($cookie): bool => str_starts_with($cookie->getName(), 'remember_'));
    $session = session()->all();
    $withSession = function () use ($session): TestResponse {
        app('auth')->forgetGuards();
        $this->flushSession();

        return $this->withSession($session)->get(route('account.profile'));
    };
    $withCookie = function () use ($remember): TestResponse {
        app('auth')->forgetGuards();
        $this->flushSession();

        return $this->call('GET', route('account.profile'), cookies: [$remember->getName() => $remember->getValue()]);
    };
    $withSession()->assertOk();
    $withCookie()->assertOk();

    app('auth')->forgetGuards();
    $this->flushSession();
    resetTo($user)->assertSessionHasNoErrors();

    $withSession()->assertRedirect(route('login'));
    $withCookie()->assertRedirect(route('login'));
});

it('keeps the keys of whom it is certain, and of the staff', function (Closure $make) {
    seedRolesAndPermissions();
    config(['hata.panel.default_role' => 'author']);
    $user = withKeys($make());

    resetTo($user)->assertSessionHasNoErrors();

    expect(keysOf($user))->toBe([1, true, true, true]);
})->with([
    'a confirmed email' => fn () => User::factory()->create(),
    'an admin with no confirmed email' => fn () => User::factory()->unverified()->withRole('admin')->create(),
    'a permission of their own' => fn () => tap(User::factory()->unverified()->create())->givePermissionTo('users.view'),
]);

it('takes the role of every new user for no staff', function () {
    seedRolesAndPermissions();
    config(['hata.panel.default_role' => 'author']);
    $user = withKeys(User::factory()->unverified()->withRole('author')->create());

    resetTo($user);

    expect(keysOf($user))->toBe([0, false, false, false]);
});

it('keeps the keys when the password could not be stored', function () {
    $user = withKeys(User::factory()->unverified()->create());
    User::saved(fn () => throw new RuntimeException('a listener of the site'));

    expect(fn () => $this->withoutExceptionHandling()->post(route('password.update'), ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'new-password', 'password_confirmation' => 'new-password']))
        ->toThrow(RuntimeException::class)
        ->and(keysOf($user))->toBe([1, true, true, true]);
});
