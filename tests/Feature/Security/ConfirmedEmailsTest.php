<?php

use App\Models\Member;
use App\Models\User;
use Hata\Actions\Fortify\CreateNewUser;
use Hata\Actions\Users\CreateSuperAdmin;
use Hata\Actions\Users\CreateUser;
use Hata\Livewire\Account\ProfilePage;
use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    config(['hata.panel.registration_enabled' => true, 'hata.panel.registration_confirms_email' => true]);
    Notification::fake();
    $this->travelTo('2026-12-28 10:30:00');
});

function register(string $email = 'olena@example.com'): TestResponse
{
    return test()->post(route('register.store'), ['name' => 'Olena Example', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password']);
}

/**
 * Somebody who signed up and has yet to follow the link, signed in.
 */
function unconfirmed(string $email = 'olena@example.com'): User
{
    register($email)->assertRedirect();
    app('auth')->forgetGuards();

    return User::query()->where('email', $email)->sole();
}

function confirmationLink(User $user, ?string $email = null): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email ?? $user->email)]);
}

function correctEmail(string $email, string $password = 'password'): TestResponse
{
    return test()->post(route('verification.address'), ['email' => $email, 'current_password' => $password]);
}

describe('sign-up', function () {
    it('is as it was while the switch is off', function () {
        config(['hata.panel.registration_confirms_email' => false]);

        $user = unconfirmed();

        Notification::assertNothingSent();
        $this->get(route('account.profile'))->assertOk();
        expect($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->hasConfirmedEmail())->toBeFalse()
            ->and(SignUp::query()->sole())->must_confirm->toBeFalse()->ip->toBe('127.0.0.1');

        // turned on later, it asks nothing of who is here
        config(['hata.panel.registration_confirms_email' => true]);
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('sends one letter and lets in only after the link', function () {
        $user = unconfirmed();

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->followingRedirects()->get(route('dashboard'))->assertOk()->assertSee('data-test="verify-email"', false)->assertSee('olena@example.com');
        app('auth')->forgetGuards();

        $this->get(confirmationLink($user))->assertRedirect();
        app('auth')->forgetGuards();

        $this->get(route('account.profile'))->assertOk();
        expect($user->fresh())->hasConfirmedEmail()->toBeTrue()
            ->and(SignUp::query()->sole()->confirmed_at)->not->toBeNull();
        Notification::assertCount(1);
    });

    it('sends one letter on a site with Laravel\'s own listener too', function () {
        Event::listen(Registered::class, SendEmailVerificationNotification::class);

        Notification::assertSentToTimes(unconfirmed(), VerifyEmail::class, 1);
    });

    it('keeps the account when the letter cannot be sent', function () {
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('smtp://user:secret@mail'));

        Log::spy();

        register()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'confirms an email') && ! str_contains($message.json_encode($context), 'secret'));
    });

    it('keeps the language of the form, and writes in it', function () {
        config(['app.locale' => 'en', 'hata.content.interface_default' => 'en', 'hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]]]);
        $this->withSession([ContentLocales::SESSION_KEY => 'uk']);

        $user = unconfirmed();

        expect($user->locale)->toBe('uk');
        Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $letter, array $channels, object $to, ?string $locale): bool => $locale === 'uk');
    });
});

describe('until the email is confirmed', function () {
    it('opens no account page, no panel and none of Fortify\'s keys to the account', function () {
        unconfirmed();
        $this->withSession(['auth.password_confirmed_at' => time()]);

        foreach (['account.profile', 'account.security', 'account.language', 'account.appearance', 'account', 'admin.dashboard', 'two-factor.qr-code', 'passkey.registration-options'] as $route) {
            $this->get(route($route))->assertRedirect(route('verification.notice'));
        }

        $this->post(route('two-factor.enable'))->assertRedirect(route('verification.notice'));
        $this->postJson(route('passkey.store'))->assertForbidden();
        expect(User::query()->sole()->two_factor_secret)->toBeNull();
    });

    it('opens no panel with a role that has it', function () {
        seedRolesAndPermissions();
        config(['hata.panel.default_role' => 'admin']);

        unconfirmed();

        $this->get(route('admin.dashboard'))->assertRedirect(route('verification.notice'));
    });

    it('lets the person sign out', function () {
        unconfirmed();

        $this->post(route('logout'))->assertRedirect();

        $this->assertGuest();
    });

    it('sends three more letters an hour, the corrected address counted', function () {
        $user = unconfirmed();

        $this->from(route('verification.notice'))->post(route('verification.send'))->assertRedirect(route('verification.notice'));
        $this->post(route('verification.send'))->assertRedirect();
        correctEmail('olena2@example.com')->assertRedirect(route('verification.notice'));
        Notification::assertSentToTimes($user, VerifyEmail::class, 4);

        $this->post(route('verification.send'))->assertStatus(429)->assertSee(__('hata::security.refused.confirm_limit'));
        correctEmail('olena3@example.com')->assertStatus(429)->assertSee('value="olena3@example.com"', false);

        Notification::assertSentToTimes($user, VerifyEmail::class, 4);
        expect($user->fresh()->email)->toBe('olena2@example.com')
            ->and(SecurityEvent::query()->sole())->count->toBe(2);

        $this->travel(61)->minutes();
        $this->post(route('verification.send'))->assertRedirect();
    });

    it('shares the site\'s ceiling with the reset letters', function () {
        config(['hata.security.resets_per_hour' => 1]);
        $user = unconfirmed();

        $this->post(route('verification.send'))->assertRedirect();
        $this->post(route('logout'));
        $this->post(route('password.email'), ['email' => $user->email])->assertStatus(429)->assertSee(__('hata::security.refused.reset_ceiling'));

        Notification::assertNotSentTo($user, ResetPassword::class);
    });
});

describe('a mistyped address', function () {
    it('is corrected with the password, and the old link confirms nothing', function () {
        $user = unconfirmed('olena@exmaple.com');
        $old = confirmationLink($user);

        correctEmail('Olena@Example.com')->assertRedirect(route('verification.notice'))->assertSessionHasNoErrors();
        app('auth')->forgetGuards();

        $user->refresh();
        expect($user->email)->toBe('olena@example.com');
        $this->get($old)->assertForbidden();
        expect($user->fresh()->hasVerifiedEmail())->toBeFalse();

        $this->get(confirmationLink($user))->assertRedirect();
        expect($user->fresh()->hasConfirmedEmail())->toBeTrue();
    });

    it('is refused with a wrong password, or somebody else\'s address, and costs no letter', function () {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = unconfirmed();

        correctEmail('other@example.com', 'wrong')->assertSessionHasErrors('current_password');
        correctEmail('taken@example.com')->assertSessionHasErrors('email');

        expect($user->fresh()->email)->toBe('olena@example.com');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    });

    it('does not tell without end which addresses have an account', function () {
        User::factory()->create(['email' => 'taken@example.com']);
        unconfirmed();

        foreach (range(1, 6) as $i) {
            correctEmail('taken@example.com')->assertSessionHasErrors('email');
        }

        foreach (['taken@example.com', 'free@example.com'] as $email) {
            correctEmail($email)->assertStatus(429)->assertSee(__('hata::security.refused.correct_limit'))->assertDontSee(__('validation.unique', ['attribute' => __('hata::common.fields.email_address')]));
        }

        $this->postJson(route('verification.address'), ['email' => 'free@example.com', 'current_password' => 'password'])->assertStatus(429)->assertJsonValidationErrors('email');
        expect(User::query()->where('email', 'free@example.com')->exists())->toBeFalse();

        $this->travel(61)->seconds();
        correctEmail('free@example.com')->assertRedirect(route('verification.notice'));
    });

    it('is not for who is in already', function () {
        $this->actingAs($user = User::factory()->unverified()->create());

        correctEmail('other@example.com')->assertRedirect();

        expect($user->fresh()->email)->toBe($user->email);
    });

    it('is not confirmed by a link followed at the same moment', function () {
        $user = unconfirmed();
        // read by the link's request, just before the address was changed by another
        $reading = User::query()->findOrFail($user->id);
        correctEmail('victim@example.com')->assertRedirect();

        expect($reading->markEmailAsVerified())->toBeFalse()
            ->and($user->fresh())->email->toBe('victim@example.com')->hasConfirmedEmail()->toBeFalse();
    });
});

describe('who is never asked', function () {
    it('is everybody without a sign-up that asks', function () {
        seedRolesAndPermissions();
        $admin = User::factory()->withRole('super-admin')->create();
        $old = User::factory()->unverified()->create();
        $made = app(CreateUser::class)->handle($admin, ['name' => 'Made Example', 'email' => 'made@example.com', 'password' => 'Password-123']);
        $chief = app(CreateSuperAdmin::class)->handle(['name' => 'Chief Example', 'email' => 'chief@example.com', 'password' => 'password']);

        foreach ([$old, $made, $chief] as $user) {
            $this->flushSession();
            $this->actingAs($user->fresh())->get(route('account.profile'))->assertOk();
        }

        // let in, and still not known to own the address
        expect($old->hasConfirmedEmail())->toBeFalse()
            ->and($made->fresh()->hasConfirmedEmail())->toBeFalse()
            ->and($chief->hasConfirmedEmail())->toBeTrue();
        Notification::assertNothingSent();
    });

    it('is nobody new on a site that is not migrated yet', function () {
        $user = User::factory()->unverified()->create();
        Schema::rename('sign_ups', 'sign_ups_away');

        try {
            expect($user->hasVerifiedEmail())->toBeTrue();
            config(['hata.panel.registration_confirms_email' => false]);
            expect(app(CreateNewUser::class)->create(['name' => 'New Example', 'email' => 'new@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->exists)->toBeTrue();
        } finally {
            Schema::rename('sign_ups_away', 'sign_ups');
        }
    });

    it('asks the table once, and only for who has no confirmed email', function () {
        $confirmed = User::factory()->create();
        $old = User::factory()->unverified()->create();
        DB::enableQueryLog();

        $confirmed->hasVerifiedEmail();
        expect(DB::getQueryLog())->toBe([]);

        $old->hasVerifiedEmail();
        $old->hasVerifiedEmail();
        expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'sign_ups')))->toHaveCount(1);
    });
});

describe('a changed address', function () {
    it('asks who signed up again', function () {
        $user = unconfirmed();
        $user->markEmailAsVerified();
        $this->actingAs($user->fresh());

        Livewire::test(ProfilePage::class)
            ->set('data.email', 'new@example.com')->set('data.current_password', 'password')
            ->call('save')->assertHasNoErrors()->assertRedirect(route('verification.notice'));

        $user->refresh();
        expect($user)->email->toBe('new@example.com')->hasConfirmedEmail()->toBeFalse()->hasVerifiedEmail()->toBeFalse()
            ->and(SignUp::query()->sole()->confirmed_at)->not->toBeNull();
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
        $this->actingAs($user)->get(route('account.profile'))->assertRedirect(route('verification.notice'));
    });

    it('asks nobody else', function () {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(ProfilePage::class)
            ->set('data.email', 'new@example.com')->set('data.current_password', 'password')
            ->call('save')->assertHasNoErrors()->assertNoRedirect();

        expect($user->fresh())->hasVerifiedEmail()->toBeTrue()->hasConfirmedEmail()->toBeFalse();
        Notification::assertNothingSent();
    });
});

it('writes the letters in Ukrainian whole', function (string $letter) {
    $user = User::factory()->create(['locale' => 'uk']);
    app()->setLocale('uk');
    $notification = $letter === VerifyEmail::class ? new VerifyEmail : new ResetPassword('token');

    $mail = $notification->toMail($user);
    $text = strip_tags((string) preg_replace('/<style.*?<\/style>/s', '', (string) $mail->render()));
    $text = str_replace([(string) config('app.name'), $mail->actionUrl, e($mail->actionUrl)], '', $text);

    expect($mail->subject)->toMatch('/^\p{Cyrillic}/u')
        ->and($text)->not->toMatch('/\b(Hello|Regards|trouble|button|password|address|rights)\b/i');
})->with([VerifyEmail::class, ResetPassword::class]);

it('works on a site whose users are in another table', function () {
    $migration = require dirname(__DIR__, 3).'/database/migrations/2026_12_28_000002_create_sign_ups_table.php';
    config(['auth.providers.users.model' => Member::class]);
    $migration->down();
    $migration->up();

    try {
        register('member@example.com')->assertRedirect();
        app('auth')->forgetGuards();

        $member = Member::query()->sole();
        Notification::assertSentToTimes($member, VerifyEmail::class, 1);
        $this->get(route('account.profile'))->assertRedirect(route('verification.notice'));

        $this->travel(8)->days();
        $this->artisan('hata:users-prune-unconfirmed')->assertSuccessful();
        expect(Member::query()->count())->toBe(0)->and(SignUp::query()->count())->toBe(0);
    } finally {
        config(['auth.providers.users.model' => User::class]);
        $migration->down();
        $migration->up();
    }
});

describe('a user who was never asked', function () {
    it('gets the letter by asking for it, and its link confirms the email', function () {
        $user = User::factory()->unverified()->create();
        expect($user->hasVerifiedEmail())->toBeTrue();

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('status');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);

        $this->get(confirmationLink($user))->assertRedirect();
        expect($user->fresh()->hasConfirmedEmail())->toBeTrue();
    });

    it('is not held', function () {
        $this->actingAs(User::factory()->unverified()->create())->get(route('account.profile'))->assertOk();
    });

    it('gets nothing once the email is confirmed', function () {
        $this->actingAs(User::factory()->create())->post(route('verification.send'))->assertRedirect();

        Notification::assertNothingSent();
    });
});
