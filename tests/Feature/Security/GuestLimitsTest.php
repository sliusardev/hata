<?php

use App\Models\User;
use Hata\Models\SecurityEvent;
use Hata\Security\GuestLimits;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['hata.panel.registration_enabled' => true, 'auth.timebox_duration' => 0]);
    Notification::fake();
    // on the half hour: no test meets the change of an hour
    $this->travelTo('2026-12-28 10:30:00');
});

/**
 * @param  array<string, mixed>  $input
 */
function signUp(string $email, string $ip = '203.0.113.7', array $input = []): TestResponse
{
    $response = test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('register.store'), [
        'name' => 'Olena Example',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$input,
    ]);
    Auth::logout();

    return $response;
}

function askReset(string $email, string $ip = '203.0.113.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('password.email'), ['email' => $email]);
}

function signIn(string $email, string $password = 'wrong', string $ip = '203.0.113.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

/**
 * @return array<string, int>
 */
function securityEvents(): array
{
    return SecurityEvent::query()->orderBy('id')->get()
        ->mapWithKeys(fn (SecurityEvent $event): array => [trim($event->type->value.' '.$event->ip) => $event->count])->all();
}

describe('sign-up', function () {
    it('takes five of a visitor in an hour', function () {
        foreach (range(1, 5) as $i) {
            signUp("person{$i}@example.com")->assertRedirect();
        }
        Event::fake([Registered::class]);

        signUp('person6@example.com')->assertStatus(429)
            ->assertSee(__('hata::security.refused.sign_up_limit'))
            ->assertSee('value="person6@example.com"', false)
            ->assertDontSee('value="password"', false);

        expect(User::query()->count())->toBe(5)
            ->and(securityEvents())->toBe(['sign_up_limit 203.0.113.7' => 1]);
        Event::assertNotDispatched(Registered::class);
        Notification::assertNothingSent();

        signUp('person7@example.com', '203.0.113.8')->assertRedirect();
        $this->travel(61)->minutes();
        signUp('person6@example.com')->assertRedirect();

        expect(User::query()->count())->toBe(7);
    });

    it('answers a script with 429 and the reason', function () {
        config(['hata.security.sign_ups_per_visitor' => 1]);
        signUp('person1@example.com');

        $this->postJson(route('register.store'), [])->assertStatus(429)
            ->assertJsonPath('errors.email.0', __('hata::security.refused.sign_up_limit'));
    });

    it('takes thirty from the whole site in an hour', function () {
        foreach (range(1, 30) as $i) {
            signUp("person{$i}@example.com", "203.0.113.{$i}")->assertRedirect();
        }

        signUp('person31@example.com', '198.51.100.1')->assertStatus(429)->assertSee(__('hata::security.refused.sign_up_ceiling'));
        signUp('person32@example.com', '198.51.100.2')->assertStatus(429);

        expect(User::query()->count())->toBe(30)
            ->and(securityEvents())->toBe(['sign_up_ceiling' => 2]);

        // what was refused did not count: a raised ceiling opens sign-up at once
        config(['hata.security.sign_ups_per_hour' => 31]);
        signUp('person33@example.com', '198.51.100.3')->assertRedirect();
        expect(User::query()->count())->toBe(31);
    });

    it('does not take a refused form for a sign-up, but only thirty tries', function () {
        foreach (range(1, 29) as $i) {
            signUp('not an address')->assertRedirect()->assertSessionHasErrors('email');
        }
        signUp('person1@example.com')->assertSessionHasNoErrors();

        signUp('person2@example.com')->assertStatus(429);

        expect(User::query()->pluck('email')->all())->toBe(['person1@example.com']);
        signUp('person3@example.com', '203.0.113.8')->assertRedirect();
    });

    it('takes two addresses of one IPv6 network for one visitor', function () {
        config(['hata.security.sign_ups_per_visitor' => 1]);

        signUp('person1@example.com', '2001:db8:1:1::1')->assertRedirect();
        signUp('person2@example.com', '2001:db8:1:1:ffff::2')->assertStatus(429);
        signUp('person3@example.com', '2001:db8:1:2::1')->assertRedirect();
    });

    it('has no limit at zero', function () {
        config(['hata.security.sign_ups_per_visitor' => 0, 'hata.security.sign_ups_per_hour' => 0]);

        foreach (range(1, 32) as $i) {
            signUp("person{$i}@example.com")->assertRedirect();
        }

        expect(User::query()->count())->toBe(32);
    });

    it('counts nothing for a person who is signed in', function () {
        config(['hata.security.sign_ups_per_hour' => 1]);

        $this->actingAs(User::factory()->create())->post(route('register.store'), [])->assertRedirect();
        Auth::logout();

        signUp('person1@example.com')->assertRedirect();
        expect(User::query()->where('email', 'person1@example.com')->exists())->toBeTrue();
    });

    it('stays hidden while registration is off, whatever the limits say', function () {
        config(['hata.panel.registration_enabled' => false]);

        signUp('person1@example.com', input: ['_gotcha' => 'x'])->assertNotFound();
        expect(securityEvents())->toBe([]);
    });
});

describe('the trap', function () {
    it('is on the form and out of a person\'s way', function () {
        $this->get(route('register'))->assertSee('name="_gotcha" tabindex="-1" autocomplete="off" aria-hidden="true" hidden', false);
    });

    it('answers a bot as it answers a person', function () {
        $person = signUp('person1@example.com');
        Event::fake([Registered::class]);

        $bot = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('register.store'), [
            'name' => 'Bot', 'email' => 'bot@example.com', 'password' => 'password', 'password_confirmation' => 'password', '_gotcha' => 'https://example.com',
        ]);

        $this->assertGuest();
        $bot->assertSessionHasNoErrors();
        expect($bot->status())->toBe($person->status())
            ->and($bot->headers->get('Location'))->toBe($person->headers->get('Location'))
            ->and(User::query()->pluck('email')->all())->toBe(['person1@example.com'])
            ->and(securityEvents())->toBe(['bot 203.0.113.9' => 1]);
        Event::assertNotDispatched(Registered::class);
        Notification::assertNothingSent();
    });

    it('takes nothing from the site\'s ceiling', function () {
        config(['hata.security.sign_ups_per_hour' => 1]);

        foreach (range(1, 3) as $i) {
            signUp('bot@example.com', input: ['_gotcha' => 'x'])->assertRedirect();
        }

        signUp('person1@example.com')->assertRedirect();
        expect(User::query()->count())->toBe(1);
    });
});

describe('forgotten password', function () {
    it('takes five requests of a visitor, and refuses with the same words whoever has a mailbox here', function () {
        $users = User::factory()->count(6)->create();
        foreach ($users->take(5) as $user) {
            askReset($user->email)->assertRedirect()->assertSessionHasNoErrors();
        }
        Notification::assertSentTimes(ResetPassword::class, 5);
        // the page after the last one takes its "sent" with it
        $this->get(route('password.request'))->assertOk();

        $known = askReset($users[5]->email)->assertStatus(429)->assertSee(__('hata::security.refused.reset_limit'));
        $unknown = askReset('nobody@example.com')->assertStatus(429);

        $page = fn (TestResponse $response, string $email): string => (string) preg_replace('/(_token" value|csrf-token" content|data-csrf)="[^"]*"/', '', str_replace(e($email), '', (string) $response->getContent()));
        expect($page($unknown, 'nobody@example.com'))->toBe($page($known, $users[5]->email))
            ->and(securityEvents())->toBe(['reset_request 203.0.113.7' => 5, 'reset_limit 203.0.113.7' => 2]);
        Notification::assertSentTimes(ResetPassword::class, 5);

        askReset($users[5]->email, '203.0.113.8')->assertRedirect();
        Notification::assertSentTimes(ResetPassword::class, 6);
    });

    it('counts a request for a mailbox nobody has here', function () {
        config(['hata.security.resets_per_visitor' => 1]);

        askReset('nobody@example.com')->assertRedirect();
        askReset(User::factory()->create()->email)->assertStatus(429);

        Notification::assertNothingSent();
    });

    it('leaves the address of who asked, and never the mailbox', function () {
        askReset('nobody@example.com');
        askReset('olena@example.com');
        askReset('olena@example.com', '2001:db8:1:1::5');
        askReset('olena@example.com', '2001:db8:1:1::6');

        expect(securityEvents())->toBe(['reset_request 203.0.113.7' => 2, 'reset_request 2001:db8:1:1::/64' => 2])
            ->and(json_encode(SecurityEvent::query()->get()))->not->toContain('example.com');
    });

    it('refuses an admin at the ceiling as it does anybody, so the answer tells nobody whose email it is', function () {
        seedRolesAndPermissions();
        config(['hata.security.resets_per_hour' => 1]);
        $admin = User::factory()->withRole('super-admin')->create();
        askReset('olena@example.com')->assertRedirect();

        foreach ([$admin->email, User::factory()->create()->email, 'nobody@example.com'] as $i => $email) {
            askReset($email, "203.0.113.2{$i}")->assertStatus(429)->assertSee(__('hata::security.refused.reset_ceiling'));
        }

        Notification::assertSentTimes(ResetPassword::class, 0);
    });

    it('has a ceiling for the whole site', function () {
        expect(config('hata.security.resets_per_hour'))->toBe(60);
        config(['hata.security.resets_per_hour' => 2]);

        foreach (range(1, 3) as $i) {
            askReset(User::factory()->create()->email, "203.0.113.{$i}")->assertStatus($i < 3 ? 302 : 429);
        }

        // the two that were let through are the trail to the third
        expect(securityEvents())->toBe(['reset_request 203.0.113.1' => 1, 'reset_request 203.0.113.2' => 1, 'reset_ceiling' => 1]);
        Notification::assertSentTimes(ResetPassword::class, 2);
    });
});

describe('sign-in', function () {
    it('stops a visitor after thirty failures over any emails', function () {
        $user = User::factory()->create();
        foreach (range(1, 30) as $i) {
            signIn("person{$i}@example.com")->assertRedirect()->assertSessionHasErrors('email');
        }

        signIn($user->email, 'password')->assertStatus(429)->assertSee(__('hata::security.refused.sign_in_limit'));
        $this->assertGuest();
        expect(securityEvents())->toBe(['sign_in_limit 203.0.113.7' => 1]);

        signIn($user->email, 'password', '203.0.113.8');
        $this->assertAuthenticated();
        Auth::logout();

        $this->travel(11)->minutes();
        signIn($user->email, 'password');
        $this->assertAuthenticated();
    });

    it('does not count a good one', function () {
        config(['hata.security.sign_in_failures' => 1]);

        foreach (User::factory()->count(3)->create() as $user) {
            signIn($user->email, 'password')->assertRedirect();
            $this->assertAuthenticated();
            Auth::logout();
        }

        signIn('person1@example.com')->assertRedirect();
        signIn('person2@example.com')->assertStatus(429);
    });

    it('does not count what the limit per email refused', function () {
        config(['hata.security.sign_in_failures' => 6]);

        foreach (range(1, 9) as $i) {
            signIn('person1@example.com')->assertStatus($i <= 5 ? 302 : 429);
        }

        signIn('person2@example.com')->assertRedirect();
        signIn('person3@example.com')->assertStatus(429)->assertSee(__('hata::security.refused.sign_in_limit'));
    });
});

it('lets a person through when the cache is down, and says so without its secrets', function () {
    Event::fake([MessageLogged::class]);
    $this->mock(RateLimiter::class)->shouldReceive('hit')->andThrow(new RuntimeException('redis://user:secret@cache'));

    signUp('person1@example.com')->assertRedirect();
    askReset('person1@example.com')->assertRedirect();

    expect(User::query()->count())->toBe(1);
    Notification::assertSentTimes(ResetPassword::class, 1);
    Event::assertDispatched(MessageLogged::class, fn (MessageLogged $log): bool => $log->level === 'warning' && ! str_contains($log->message.json_encode($log->context), 'secret'));
});

it('takes its numbers from the site\'s settings', function () {
    expect(Arr::except(config('hata.security'), 'turnstile'))->toBe([
        'sign_ups_per_visitor' => 5,
        'sign_ups_per_hour' => 30,
        'resets_per_visitor' => 5,
        'resets_per_hour' => 60,
        'sign_in_failures' => 30,
        'unconfirmed_days' => 7,
        'mails_per_minute' => 60,
    ]);

    app(SiteSettings::class)->put([
        'security_sign_ups_per_visitor' => 1,
        'security_sign_ups_per_hour' => 2,
        'security_resets_per_visitor' => 3,
        'security_resets_per_hour' => 4,
        'security_sign_in_failures' => 5,
        'security_unconfirmed_days' => 6,
        'security_mails_per_minute' => 7,
    ]);

    expect(array_values(Arr::except(config('hata.security'), 'turnstile')))->toBe([1, 2, 3, 4, 5, 6, 7]);
});

it('names a refusal in both languages', function (string $kind) {
    foreach (['en', 'uk'] as $locale) {
        expect(__("hata::security.refused.{$kind}", locale: $locale))->not->toStartWith('hata::');
    }
})->with(['sign_up_limit', 'sign_up_ceiling', 'reset_limit', 'reset_ceiling', 'confirm_limit', 'sign_in_limit']);

it('gives back on a store that adds nothing below zero', function () {
    // Memcached's increment takes no negative number
    Cache::extend('strict', fn () => Cache::repository(new class extends ArrayStore
    {
        public function increment($key, $value = 1)
        {
            return $value < 0 ? throw new LogicException('not below zero') : parent::increment($key, $value);
        }

        public function decrement($key, $value = 1)
        {
            return parent::increment($key, -$value);
        }
    }));
    config(['cache.stores.strict' => ['driver' => 'strict'], 'cache.limiter' => 'strict', 'hata.security.sign_in_failures' => 1]);
    app()->forgetInstance(RateLimiter::class);
    app()->forgetInstance(GuestLimits::class);

    $request = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']);

    foreach (range(1, 3) as $i) {
        expect(app(GuestLimits::class)->signIn($request))->toBeNull();
        app(GuestLimits::class)->giveBackSignIn($request);
    }

    expect(app(GuestLimits::class)->signIn($request))->toBeNull()->and(app(GuestLimits::class)->signIn($request))->not->toBeNull();
});

it('gives back nothing when the hour has ended meanwhile', function () {
    config(['hata.security.sign_in_failures' => 1]);
    $request = Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']);
    $limits = app(GuestLimits::class);

    expect($limits->signIn($request))->toBeNull();
    $this->travel(11)->minutes();
    $limits->giveBackSignIn($request);

    expect($limits->signIn($request))->toBeNull()->and($limits->signIn($request))->not->toBeNull();
});
