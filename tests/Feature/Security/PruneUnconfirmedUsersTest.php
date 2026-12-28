<?php

use App\Models\User;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Security\SecurityEventType;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(fn () => config(['hata.panel.registration_confirms_email' => true]));

/**
 * @param  array<string, mixed>  $signUp
 */
function signedUp(int $daysAgo = 8, array $signUp = [], array $user = []): User
{
    $made = User::factory()->unverified()->create($user);
    test()->travel(-$daysAgo)->days();
    SignUp::query()->create(['user_id' => $made->id, 'ip' => '203.0.113.7', 'must_confirm' => true, ...$signUp]);
    test()->travelBack();

    return $made;
}

function pruneUnconfirmed(): void
{
    test()->artisan('hata:users-prune-unconfirmed')->assertSuccessful();
}

it('deletes who never confirmed, and says how many', function () {
    signedUp();
    signedUp();
    $young = signedUp(6);

    pruneUnconfirmed();

    expect(User::query()->pluck('id')->all())->toBe([$young->id])
        ->and(SignUp::query()->count())->toBe(1)
        ->and(SecurityEvent::query()->sole())->type->toBe(SecurityEventType::AccountsDeleted)->data->toBe(['count' => 2]);
});

it('keeps everybody it is not sure of', function (Closure $make) {
    seedRolesAndPermissions();
    config(['hata.panel.default_role' => 'author']);
    $user = $make();

    pruneUnconfirmed();

    expect(User::query()->whereKey($user->id)->exists())->toBeTrue()
        ->and(SecurityEvent::query()->count())->toBe(0);
})->with([
    'nobody asked them' => fn () => signedUp(signUp: ['must_confirm' => false]),
    'no sign-up' => fn () => User::factory()->unverified()->create(['created_at' => now()->subYear()]),
    'confirmed' => fn () => signedUp(user: ['email_verified_at' => now()]),
    'confirmed once, another address now' => fn () => signedUp(signUp: ['confirmed_at' => now()->subDays(8)]),
    'corrected the address lately' => fn () => tap(signedUp(), fn (User $user) => SignUp::query()->update(['updated_at' => now()])),
    'another role' => fn () => tap(signedUp(), fn (User $user) => $user->assignRole('editor')),
    'a permission' => fn () => tap(signedUp(), fn (User $user) => $user->givePermissionTo('users.view')),
    'wrote something' => fn () => tap(signedUp(), fn (User $user) => Entry::factory()->create(['author_id' => $user->id])),
    'uploaded something' => fn () => tap(signedUp(), fn (User $user) => Media::factory()->create(['uploaded_by' => $user->id])),
]);

it('deletes who has only the role of every new user', function () {
    seedRolesAndPermissions();
    config(['hata.panel.default_role' => 'author']);
    signedUp()->assignRole('author');

    pruneUnconfirmed();

    expect(User::query()->count())->toBe(0);
});

it('keeps who is named in a table of the site, whatever its foreign key would do', function () {
    Schema::create('fixture_orders', function (Blueprint $table) {
        $table->id();
        $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
    });

    try {
        $buyer = signedUp();
        signedUp();
        DB::table('fixture_orders')->insert(['buyer_id' => $buyer->id]);

        pruneUnconfirmed();

        expect(User::query()->pluck('id')->all())->toBe([$buyer->id])->and(DB::table('fixture_orders')->count())->toBe(1);
    } finally {
        Schema::drop('fixture_orders');
    }
});

it('goes on after an account that fails', function () {
    $stuck = signedUp();
    signedUp();
    User::deleting(fn (User $user) => $user->id === $stuck->id ? throw new RuntimeException('a listener of the site') : null);

    pruneUnconfirmed();

    expect(User::query()->pluck('id')->all())->toBe([$stuck->id]);
});

it('keeps all with zero days or the switch off, and refuses days that make no sense', function () {
    signedUp(400);

    config(['hata.security.unconfirmed_days' => 0]);
    pruneUnconfirmed();
    config(['hata.security.unconfirmed_days' => 7, 'hata.panel.registration_confirms_email' => false]);
    pruneUnconfirmed();
    config(['hata.security.unconfirmed_days' => -1]);
    $this->artisan('hata:users-prune-unconfirmed')->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('runs daily from Hata\'s schedule', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'hata:users-prune-unconfirmed'));

    expect($event?->expression)->toBe('0 0 * * *');
});

it('forgets the address of a sign-up after thirty days, and only it', function () {
    signedUp(31);
    signedUp(29);

    $this->artisan('hata:security-prune')->assertSuccessful();

    expect(SignUp::query()->orderBy('id')->pluck('ip')->all())->toBe([null, '203.0.113.7'])
        ->and(SignUp::query()->orderBy('id')->first()->updated_at->isBefore(now()->subDays(30)))->toBeTrue();
});
