<?php

use App\Models\User;
use Hata\Livewire\Account\ProfilePage;
use Hata\Livewire\Account\SecurityPage;
use Hata\Models\SecurityEvent;
use Hata\Security\Impersonation;
use Hata\Security\SecurityEventType;
use Illuminate\Support\Facades\Hash;
use Laravel\Passkeys\Passkey;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->boss = User::factory()->withRole('super-admin')->create(['name' => 'Boss']);
    $this->buyer = User::factory()->create(['name' => 'Buyer']);
});

function signInAs(User $user): void
{
    test()->actingAs(test()->boss);
    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->callAction('impersonate', record: $user);
}

it('signs in as a user and returns', function () {
    signInAs($this->buyer);

    $this->assertAuthenticatedAs($this->buyer);
    expect(app(Impersonation::class)->active())->toBeTrue();

    $this->get('/')->assertOk()->assertSee('data-hata-impersonation', false)->assertSee('Buyer')
        ->assertSee(route('impersonation.leave'), false);

    $this->post(route('impersonation.leave'))->assertRedirect();

    $this->assertAuthenticatedAs($this->boss);
    $this->get('/')->assertOk()->assertDontSee('data-hata-impersonation', false);

    expect(SecurityEvent::query()->orderBy('id')->get()->map(fn (SecurityEvent $event): array => [$event->type, $event->user_id, $event->data['as']])->all())
        ->toBe([
            [SecurityEventType::ImpersonationStarted, $this->boss->id, 'Buyer'],
            [SecurityEventType::ImpersonationEnded, $this->boss->id, 'Buyer'],
        ]);
});

it('returns on sign-out, without touching the user\'s remember me', function () {
    $token = $this->buyer->remember_token;
    signInAs($this->buyer);

    $this->post(route('logout'))->assertRedirect();

    $this->assertAuthenticatedAs($this->boss);
    expect($this->buyer->fresh()->remember_token)->toBe($token);
});

it('is for who has the permission, which no system role gets by itself', function () {
    $admin = User::factory()->withRole('admin')->create();
    $allowed = User::factory()->withPermissions(['admin.access', 'users.view', 'users.impersonate'])->create();
    $impersonation = app(Impersonation::class);

    expect($impersonation->allows($admin, $this->buyer))->toBeFalse()
        ->and($impersonation->allows($allowed, $this->buyer))->toBeTrue()
        ->and($impersonation->allows($allowed, $allowed))->toBeFalse()
        ->and($impersonation->allows($allowed, $this->boss))->toBeFalse()
        ->and($impersonation->allows($allowed, $admin))->toBeFalse()
        ->and($impersonation->allows($this->boss, User::factory()->withRole('super-admin')->create()))->toBeFalse();

    $this->actingAs($admin);
    Livewire::test('hata::admin.resources.index', ['resource' => 'users'])->assertActionHidden('impersonate', record: $this->buyer);
});

it('keeps the account of the user out of reach', function (array $change) {
    signInAs($this->buyer);
    $user = auth()->user();

    expect(fn () => $user->forceFill($change)->save())->toThrow(HttpException::class);
})->with([
    'password' => [['password' => 'another-password']],
    'email' => [['email' => 'another@example.test']],
    'two factor' => [['two_factor_secret' => 'secret']],
]);

it('lets the rest of the account change, but neither delete it nor open its security', function () {
    signInAs($this->buyer);
    $user = auth()->user();

    $user->forceFill(['name' => 'Renamed'])->save();

    expect($this->buyer->fresh()->name)->toBe('Renamed')
        ->and(fn () => $user->delete())->toThrow(HttpException::class)
        ->and(fn () => (new Passkey)->forceFill(['user_id' => $user->id, 'name' => 'Key', 'credential_id' => 'x', 'credential' => []])->save())->toThrow(HttpException::class);

    $this->post('/user/two-factor-authentication')->assertForbidden();
    Livewire::test(SecurityPage::class)->assertForbidden();
    Livewire::test(ProfilePage::class)->assertOk()
        ->set('data.email', 'another@example.test')->set('data.current_password', 'password')->call('save')->assertForbidden();

    expect(Hash::check('another-password', $this->buyer->fresh()->password))->toBeFalse();
});

it('counts only for the user it was started for', function () {
    signInAs($this->buyer);

    $this->actingAs(User::factory()->create());

    expect(app(Impersonation::class)->active())->toBeFalse();
    $this->post(route('impersonation.leave'))->assertNotFound();
});

it('signs out instead of returning to who may no longer do it', function () {
    $allowed = User::factory()->withPermissions(['admin.access', 'users.view', 'users.impersonate'])->create();
    $this->boss = $allowed;
    signInAs($this->buyer);
    $allowed->syncPermissions([]);

    $this->post(route('impersonation.leave'))->assertRedirect();

    $this->assertGuest();
});

it('lands a user without a panel on a page that opens', function () {
    signInAs($this->buyer);

    $this->followingRedirects()->get(route('dashboard'))->assertOk()->assertSee('data-hata-impersonation', false);
});
