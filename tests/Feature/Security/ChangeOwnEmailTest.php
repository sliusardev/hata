<?php

use App\Models\User;
use Hata\Actions\Users\ChangeOwnEmail;
use Hata\Models\SignUp;
use Hata\Security\GuestLimits;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

it('changes the email, forgets the confirmation and writes to the new address', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $signUp = SignUp::record($user, '127.0.0.1');
    SignUp::query()->update(['confirmed_at' => null]);

    app(ChangeOwnEmail::class)->handle($user, ' New@Example.com', request());

    expect($user->fresh())->email->toBe('new@example.com')->hasConfirmedEmail()->toBeFalse()
        // the old one was confirmed, so the account is never taken for one that confirmed nothing
        ->and(SignUp::query()->sole()->confirmed_at)->not->toBeNull();
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

it('leaves a confirmed address alone when nothing changes', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);

    app(ChangeOwnEmail::class)->handle($user, 'OLD@example.com', request());

    expect($user->fresh()->hasConfirmedEmail())->toBeTrue();
    Notification::assertNothingSent();
});

it('changes the email when the letters\' limit is reached, without a letter', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    foreach (range(1, 3) as $time) {
        expect(app(GuestLimits::class)->confirmation(request(), $user))->toBeNull();
    }

    app(ChangeOwnEmail::class)->handle($user, 'new@example.com', request());

    expect($user->fresh()->email)->toBe('new@example.com');
    Notification::assertNothingSent();
});
