<?php

use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\FormPost;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentsPath;
use Hata\Payments\PaymentState;
use Hata\Payments\TestProvider;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\ReservedSlugs;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['hata.content.locales' => [['code' => 'en', 'active' => true], ['code' => 'uk', 'active' => true]]]);
    ScriptedProvider::reset();
    Hata::payments()->add(ScriptedProvider::class)->add(LeanProvider::class);
});

/**
 * @param  array<string, mixed>  $gateway
 */
function pagePayment(string $type = 'scripted', array $gateway = [], PaymentMode $mode = PaymentMode::Charge): Payment
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 123450]);

    return app(Cashier::class)->request($booking, PaymentGateway::factory()->create(['type' => $type, ...$gateway]), $mode);
}

it('shows the sum, the description and "Pay" in the language of the payment, and opens nothing', function () {
    $payment = pagePayment();

    $response = $this->get(hata_payment_url($payment))->assertOk()
        ->assertSee('Booking 7')
        ->assertSee(__('hata::payments.page.pay', locale: 'uk'))
        ->assertSee('data-test="payment-pay"', false)
        ->assertSee('/bookings/'.$payment->subject_id)
        ->assertSee('name="robots" content="noindex', false)
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Referrer-Policy', 'same-origin');

    expect(preg_replace('/\s/u', ' ', $response->getContent()))->toContain('1 234,50 ₴')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(hata_payment_url($payment))->toBe(url('/pay/'.$payment->token))
        ->and(PaymentAttempt::query()->count())->toBe(0)
        ->and(ScriptedProvider::$calls)->toBe([]);
});

it('answers 404 to an unknown token, and to one in other letters', function () {
    $payment = pagePayment();
    $payment->forceFill(['token' => 'abcdefghijklmnopqrstuvwxyz'])->save();

    $this->get('/pay/'.str_repeat('x', 26))->assertNotFound();
    $this->get('/pay/ABCDEFGHIJKLMNOPQRSTUVWXYZ')->assertNotFound();
});

it('sends the buyer to the provider, twice to the same attempt', function () {
    $payment = pagePayment();
    $first = $this->post(hata_payment_url($payment))->assertStatus(303);
    $attempt = $payment->attempts()->sole();

    $first->assertRedirect('https://pay.test/'.$attempt->reference);
    $this->post(hata_payment_url($payment))->assertRedirect('https://pay.test/'.$attempt->reference);
    expect($payment->attempts()->count())->toBe(1);
});

it('draws a form for the provider, and a view of its own', function () {
    ScriptedProvider::$on['start'] = fn () => new FormPost('https://pay.test/form', ['data' => '"x"', 'names' => ['a', 'b']]);

    $this->post(hata_payment_url(pagePayment()))->assertOk()
        ->assertSee('action="https://pay.test/form"', false)
        ->assertSee('name="data" value="&quot;x&quot;"', false)
        ->assertSee('name="names[]" value="b"', false);

    $payment = pagePayment('test');
    $this->post(hata_payment_url($payment))->assertOk()
        ->assertSee(route('payments.test', $payment->attempts()->sole()->reference))
        ->assertSee('value="refuse"', false);
});

it('pays and refuses on the page of the test provider', function () {
    $payment = pagePayment('test');
    $this->post(hata_payment_url($payment));
    $address = route('payments.test', $payment->attempts()->sole()->reference);

    $this->get($address)->assertOk()->assertSee('value="pay"', false);
    $this->post($address, ['answer' => 'other'])->assertNotFound();
    $this->post($address, ['answer' => 'refuse'])->assertRedirect(hata_payment_url($payment).'/return');
    $this->get(hata_payment_url($payment).'/return')->assertSee('data-test="payment-failed"', false)->assertSee('data-test="payment-pay"', false);

    $this->post(hata_payment_url($payment));
    $again = $payment->attempts()->latest('id')->first();
    $this->post(route('payments.test', $again->reference), ['answer' => 'pay'])->assertRedirect(hata_payment_url($payment).'/return');

    expect($payment->refresh()->state)->toBe(PaymentState::Paid);
    $this->post(route('payments.test', $again->reference), ['answer' => 'pay'])->assertRedirect(hata_payment_url($payment));
});

it('has no page of the test provider in production', function () {
    $payment = pagePayment('test');
    $this->post(hata_payment_url($payment));
    $address = route('payments.test', $payment->attempts()->sole()->reference);
    app()->detectEnvironment(fn (): string => 'production');

    $this->get($address)->assertNotFound();
    $this->withoutMiddleware()->post($address, ['answer' => 'pay'])->assertNotFound();
});

it('offers no button once there is nothing to pay', function (PaymentState $state) {
    $payment = pagePayment();
    $payment->forceFill(['state' => $state, 'captured_amount' => $state === PaymentState::Paid ? 123450 : 0])->save();

    $this->get(hata_payment_url($payment))->assertOk()
        ->assertSee('data-test="payment-'.$state->value.'"', false)
        ->assertDontSee('data-test="payment-pay"', false);
    $this->post(hata_payment_url($payment))->assertStatus(422)->assertSee(__('hata::payments.errors.closed', locale: 'uk'));
    expect(ScriptedProvider::$calls)->toBe([]);
})->with([PaymentState::Paid, PaymentState::Held, PaymentState::Released, PaymentState::Cancelled]);

it('believes the provider on the return, never the address', function () {
    ScriptedProvider::$on['complete'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Pending);
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));

    $this->get(hata_payment_url($payment).'/return?status=success')->assertOk()->assertSee('data-test="payment-waiting"', false);

    expect($payment->refresh()->state)->toBe(PaymentState::Pending);
});

it('completes the payment on the return, once', function () {
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));

    $this->get(hata_payment_url($payment).'/return?approved=yes')->assertOk()->assertSee('data-test="payment-paid"', false);
    $this->get(hata_payment_url($payment).'/return?approved=yes')->assertOk();

    expect($payment->refresh()->state)->toBe(PaymentState::Paid)
        ->and(ScriptedProvider::given('complete'))->toBe(['yes']);
});

it('takes a return by POST from another site, without a token or a session', function () {
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));
    $address = hata_payment_url($payment).'/return';
    // CSRF is checked outside tests only
    app()->detectEnvironment(fn (): string => 'production');

    $response = $this->withHeaders(['Sec-Fetch-Site' => 'cross-site'])->post($address, ['approved' => 'yes'])->assertStatus(303)->assertRedirect($address);

    // a cookie of a new session here would sign the buyer out
    expect($response->headers->getCookies())->toBe([])
        ->and($payment->refresh()->state)->toBe(PaymentState::Paid)
        ->and(ScriptedProvider::given('complete'))->toBe(['yes']);
    $this->get($address)->assertOk()->assertSee('data-test="payment-paid"', false);
    $this->post('/pay/'.str_repeat('x', 26).'/return')->assertNotFound();
});

it('believes nothing a return by POST says', function () {
    ScriptedProvider::$on['complete'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Pending);
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));

    $this->post(hata_payment_url($payment).'/return?status=paid', ['status' => 'paid', 'state' => 'paid', 'amount' => 123450])->assertStatus(303);

    expect($payment->refresh())->state->toBe(PaymentState::Pending)->captured_amount->toBe(0);
});

it('says that it waits when the provider does not answer on the return, and tells no secret', function () {
    ScriptedProvider::$on['complete'] = fn () => throw new RuntimeException('key-123');
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));

    $this->get(hata_payment_url($payment).'/return')->assertOk()->assertSee('data-test="payment-waiting"', false)->assertDontSee('key-123');
});

it('asks the provider on the return at most ten times in ten minutes', function () {
    ScriptedProvider::$on['complete'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Pending);
    $payment = pagePayment();
    $this->post(hata_payment_url($payment));

    foreach (range(1, 12) as $time) {
        $this->get(hata_payment_url($payment).'/return')->assertOk();
    }

    expect(ScriptedProvider::given('complete'))->toHaveCount(10);
});

it('shows a buyer no word about keys when the provider refuses to open', function () {
    ScriptedProvider::$on['start'] = fn () => throw PaymentFailed::because('settings_unreadable');

    $this->post(hata_payment_url(pagePayment()))->assertStatus(422)
        ->assertDontSee('APP_KEY')
        ->assertSee(__('hata::payments.page.error', locale: 'uk'));
});

it('refuses the eleventh start of a payment, and of a visitor', function () {
    $payment = pagePayment();

    foreach (range(1, 10) as $time) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$time}"])->post(hata_payment_url($payment))->assertStatus(303);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post(hata_payment_url($payment))->assertTooManyRequests()
        ->assertSee(__('hata::payments.page.too_many', locale: 'uk'));

    foreach (range(1, 10) as $time) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])->post(hata_payment_url(pagePayment('lean')))->assertStatus(303);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])->post(hata_payment_url(pagePayment('lean')))->assertTooManyRequests();
    $this->travel(11)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])->post(hata_payment_url($payment))->assertStatus(303);
});

it('offers nothing while online payment, or the gateway, is off', function () {
    $payment = pagePayment();
    $payment->gateway->update(['is_active' => false]);
    $this->get(hata_payment_url($payment))->assertOk()->assertDontSee('data-test="payment-pay"', false)->assertSee('data-test="payment-unavailable"', false);

    $payment->gateway->update(['is_active' => true]);
    Hata::features()->switch(['payments' => false]);
    $this->get(hata_payment_url($payment))->assertOk()->assertDontSee('data-test="payment-pay"', false);
});

it('hides a gateway in test mode from a guest in production', function () {
    seedRolesAndPermissions();
    $payment = pagePayment(gateway: ['test_mode' => true]);
    $this->get(hata_payment_url($payment))->assertOk()->assertSee('data-test="payment-test"', false);
    app()->detectEnvironment(fn (): string => 'production');
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->get(hata_payment_url($payment))->assertNotFound();
    $this->post(hata_payment_url($payment))->assertNotFound();
    $this->actingAs(User::factory()->withRole('author')->create())->post(hata_payment_url($payment))->assertNotFound();
    expect($payment->attempts()->count())->toBe(0);

    $this->actingAs(User::factory()->withRole('super-admin')->create())->post(hata_payment_url($payment))->assertStatus(303);
});

it('keeps the page of a real payment when its gateway goes into test mode', function () {
    $payment = pagePayment();
    $payment->forceFill(['state' => PaymentState::Paid, 'captured_amount' => 123450])->save();
    $payment->gateway->update(['test_mode' => true]);
    app()->detectEnvironment(fn (): string => 'production');

    $this->get(hata_payment_url($payment))->assertOk();
});

it('leads home when the record is gone, and speaks the default language when its own is off the site', function () {
    $payment = pagePayment();
    $payment->subject->delete();
    $payment->forceFill(['locale' => 'zz'])->save();

    $this->get(hata_payment_url($payment))->assertOk()->assertDontSee('/bookings/')->assertSee(__('hata::payments.page.home', locale: app(ContentLocales::class)->defaultCode()));
});

it('reserves the first segment, and refuses one that is taken', function () {
    expect(app(ReservedSlugs::class)->contains('pay'))->toBeTrue()->and(PaymentsPath::resolve())->toBe('pay');

    foreach (['', null, 'a/b', 'uk', 'account', 'login', 'admin', 'f'] as $path) {
        config(['hata.payments.path' => $path]);
        expect(fn () => PaymentsPath::resolve())->toThrow(InvalidArgumentException::class, 'hata.payments.path');
    }
});

it('takes a payment on a site whose dates are immutable', function () {
    Date::use(CarbonImmutable::class);
    $payment = pagePayment('test');
    app(Cashier::class)->start($payment);

    app(Cashier::class)->apply($payment->gateway, app(TestProvider::class)->pay($payment->attempts()->sole()->reference));

    expect($payment->refresh()->state)->toBe(PaymentState::Paid);
    Date::useDefault();
});
