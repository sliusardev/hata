<?php

use App\Models\User;
use Hata\Contracts\BotCheck;
use Hata\Livewire\Admin\Security\SecurityStatePage;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Models\SecurityEvent;
use Hata\Models\Setting;
use Hata\Resources\FormResource;
use Hata\Security\Turnstile;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    seedRolesAndPermissions();
    config(['hata.panel.registration_enabled' => true, 'auth.timebox_duration' => 0]);
    Notification::fake();
    Http::preventStrayRequests();
    $this->travelTo('2026-12-28 10:30:00');
});

function turnOnBotCheck(): void
{
    config(['hata.security.turnstile' => ['site_key' => 'site-key', 'secret' => 'secret-key']]);
}

/**
 * Cloudflare as it is: it takes the answer `good` and the secret `secret-key`.
 */
function fakeTurnstile(): void
{
    Http::fake([Turnstile::VERIFY => fn (Sent $sent) => Http::response(match (true) {
        $sent['secret'] !== 'secret-key' => ['success' => false, 'error-codes' => ['invalid-input-secret']],
        $sent['response'] === '' => ['success' => false, 'error-codes' => ['missing-input-response']],
        $sent['response'] !== 'good' => ['success' => false, 'error-codes' => ['invalid-input-response']],
        default => ['success' => true, 'error-codes' => []],
    })]);
}

function signUpWith(mixed $answer, string $email = 'person@example.com'): TestResponse
{
    $response = test()->post(route('register.store'), ['name' => 'Olena Example', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password', Turnstile::FIELD => $answer]);
    Auth::logout();

    return $response;
}

describe('without keys', function () {
    it('draws nothing and asks nobody', function (array $keys) {
        config(['hata.security.turnstile' => $keys]);
        Http::fake();

        $this->get(route('register'))->assertOk()->assertDontSee('data-hata-bot-check', false);
        signUpWith(null)->assertRedirect();

        expect(User::query()->where('email', 'person@example.com')->exists())->toBeTrue();
        Http::assertNothingSent();
    })->with([
        'none' => [['site_key' => null, 'secret' => null]],
        'one of the two' => [['site_key' => 'site-key', 'secret' => null]],
    ]);
});

describe('the sign-in pages', function () {
    beforeEach(function () {
        turnOnBotCheck();
        fakeTurnstile();
    });

    it('have the widget where it is asked', function () {
        $this->get(route('register'))->assertSee('data-hata-bot-check', false)->assertSee('site-key')->assertDontSee('secret-key');
        $this->get(route('password.request'))->assertSee('data-hata-bot-check', false);
        $this->get(route('login'))->assertDontSee('data-hata-bot-check', false);
    });

    it('sign up who passes', function () {
        signUpWith('good')->assertRedirect()->assertSessionHasNoErrors();

        expect(User::query()->where('email', 'person@example.com')->exists())->toBeTrue();
        Http::assertSentCount(1);
        Http::assertSent(fn (Sent $sent): bool => $sent->isForm() && $sent->data() === ['secret' => 'secret-key', 'response' => 'good']);
    });

    it('refuse who does not, with what was typed', function (mixed $answer) {
        signUpWith($answer)->assertStatus(422)
            ->assertSee(__('hata::security.refused.bot_check'))
            ->assertSee('value="person@example.com"', false)
            ->assertSee('data-hata-bot-check', false);

        expect(User::query()->where('email', 'person@example.com')->exists())->toBeFalse()
            ->and(SecurityEvent::query()->sole()->type->value)->toBe('bot_check');
    })->with(['nothing' => null, 'a wrong answer' => 'bad', 'an array' => [['good']], 'one too long' => str_repeat('a', 2049)]);

    it('do not use up the ceiling of the site on robots', function () {
        config(['hata.security.sign_ups_per_hour' => 1, 'hata.security.resets_per_hour' => 1]);
        $user = User::factory()->create();

        signUpWith('bad')->assertStatus(422);
        signUpWith('good')->assertRedirect();

        $this->post(route('password.email'), ['email' => $user->email])->assertStatus(422);
        Notification::assertNothingSentTo($user);
        $this->post(route('password.email'), ['email' => $user->email, Turnstile::FIELD => 'good'])->assertRedirect();
        Notification::assertSentTo($user, ResetPassword::class);
    });

    it('stop asking Cloudflare about a visitor over the limit', function () {
        foreach (range(1, 31) as $try) {
            $last = signUpWith('bad');
        }

        $last->assertStatus(429);
        Http::assertSentCount(30);
    });

    it('answer a script', function () {
        $this->postJson(route('register.store'), [])->assertStatus(422)->assertJsonPath('errors.email.0', __('hata::security.refused.bot_check'));
    });
});

it('lets people through when the fault is not theirs, and says so in the log', function (Closure $answer) {
    turnOnBotCheck();
    Http::fake([Turnstile::VERIFY => $answer]);
    $logged = [];
    Event::listen(function (MessageLogged $log) use (&$logged): void {
        $logged[] = $log->message.json_encode($log->context);
    });

    signUpWith(null)->assertRedirect()->assertSessionHasNoErrors();

    expect(implode($logged))->toContain('Turnstile')->not->toContain('secret-key');
})->with([
    'no connection' => [fn () => Http::failedConnection()],
    'an error page' => [fn () => Http::response('<html>', 503)],
    'a secret taken back' => [fn () => Http::response(['success' => false, 'error-codes' => ['invalid-input-secret']])],
    'its own error' => [fn () => Http::response(['success' => false, 'error-codes' => ['internal-error']])],
]);

describe('a public form', function () {
    beforeEach(function () {
        turnOnBotCheck();
        fakeTurnstile();
    });

    it('asks for it only with its switch on, and does not store the answer', function () {
        $open = InboxForm::factory()->create();
        $asks = InboxForm::factory()->create(['bot_check' => true]);
        $from = ['Referer' => 'http://localhost/contacts'];

        $this->post($open->url(), ['name' => 'a'], $from)->assertStatus(303);
        Http::assertNothingSent();

        $this->post($asks->url(), ['name' => 'a'], $from)->assertStatus(422)->assertSee(__('hata::inbox.refused.bot_check'));
        $this->postJson($asks->url(), ['name' => 'a', Turnstile::FIELD => 'bad'], $from)->assertStatus(422)->assertExactJson(['ok' => false, 'error' => 'bot_check']);
        expect(InboxMessage::query()->where('form_id', $asks->id)->count())->toBe(0);

        $this->postJson($asks->url(), ['name' => 'a', Turnstile::FIELD => 'good'], $from)->assertOk();
        expect(InboxMessage::query()->where('form_id', $asks->id)->sole()->data)->toBe(['name' => 'a']);
    });

    it('answers a caught bot as ever, with no question to Cloudflare', function () {
        $form = InboxForm::factory()->create(['bot_check' => true]);

        $this->post($form->url(), ['name' => 'a', '_gotcha' => 'x'], ['Referer' => 'http://localhost/'])->assertStatus(303);
        Http::assertNothingSent();
    });

    it('has its widget in a theme by the key', function () {
        InboxForm::factory()->create(['key' => 'contact', 'bot_check' => true]);
        InboxForm::factory()->create(['key' => 'open']);

        expect(Blade::render("@hataBotCheck('contact')"))->toContain('data-hata-bot-check')
            ->and(Blade::render("@hataBotCheck('open')"))->toBe('')
            ->and(Blade::render("@hataBotCheck('nobody')"))->toBe('');
    });

    it('has the widget in the example of its HTML', function () {
        $this->actingAs(User::factory()->withRole('super-admin')->create());
        $form = InboxForm::factory()->create(['bot_check' => true]);
        $example = fn (): string => (string) view('hata::partials.admin.inbox.form-example', ['record' => $form->fresh()]);

        expect($example())->toContain('cf-turnstile')->toContain('data-response-field-name');
        $form->update(['bot_check' => false]);
        expect($example())->not->toContain('cf-turnstile');
        $this->get(app(FormResource::class)->getUrl('edit', ['record' => $form]))->assertOk();
    });
});

describe('the keys', function () {
    beforeEach(function () {
        fakeTurnstile();
        $this->actingAs(User::factory()->withPermissions(['admin.access', 'security.view', 'security.manage'])->create());
    });

    it('are saved together, the secret encrypted, and switch it on', function () {
        Livewire::test(SecurityStatePage::class)
            ->set('data.security_turnstile_site_key', 'site-key')->set('data.security_turnstile_secret', 'secret-key')
            ->call('save')->assertHasNoErrors();

        expect(app(BotCheck::class)->isActive())->toBeTrue()
            ->and(config('hata.security.turnstile.secret'))->toBe('secret-key')
            ->and((string) Setting::query()->where('key', 'security_turnstile_secret')->toBase()->value('value'))->not->toContain('secret-key');
        $this->get(route('admin.pages.security-state'))->assertSeeHtml('data-test="bot-check-preview"')->assertDontSee('secret-key');
    });

    it('are refused when they cannot work', function (?string $site, string $secret, string $field) {
        Livewire::test(SecurityStatePage::class)
            ->set('data.security_turnstile_site_key', $site)->set('data.security_turnstile_secret', $secret)
            ->call('save')->assertHasErrors('data.'.$field);

        expect(app(BotCheck::class)->isActive())->toBeFalse();
    })->with([
        'no secret' => ['site-key', '', 'security_turnstile_secret'],
        'no site key' => ['', 'secret-key', 'security_turnstile_site_key'],
        'a wrong secret' => ['site-key', 'other', 'security_turnstile_secret'],
    ]);

    it('are tried with the answer of the page\'s own widget', function () {
        turnOnBotCheck();
        $page = Livewire::test(SecurityStatePage::class)->assertSee(__('hata::security.bot_check.secret_env'));

        expect($page->call('tryBotCheck', 'good')->effects['returns'][0])->toBe('works')
            ->and($page->call('tryBotCheck', 'of another widget')->effects['returns'][0])->toBe('refused');
        config(['hata.security.turnstile.secret' => 'other']);
        expect($page->call('tryBotCheck', 'good')->effects['returns'][0])->toBe('unknown');

        $this->actingAs(User::factory()->withPermissions(['admin.access', 'security.view'])->create());
        Livewire::test(SecurityStatePage::class)->call('tryBotCheck', 'good')->assertForbidden();
    });

    it('go together when the site key is cleared', function () {
        app(SiteSettings::class)->put(['security_turnstile_site_key' => 'site-key', 'security_turnstile_secret' => 'secret-key']);

        Livewire::test(SecurityStatePage::class)->set('data.security_turnstile_site_key', '')->call('save')->assertHasNoErrors();

        expect(app(SiteSettings::class)->has('security_turnstile_secret'))->toBeFalse()
            ->and(app(BotCheck::class)->isActive())->toBeFalse();
    });
});
