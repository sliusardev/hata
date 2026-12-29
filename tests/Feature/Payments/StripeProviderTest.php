<?php

use App\Models\Booking;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Payments\Redirect;
use Hata\Payments\StripeProvider;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\StripeServer as Server;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->stripe = new Server;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 at Stripe.
 */
function stripeAttempt(PaymentMode $mode = PaymentMode::Charge): PaymentAttempt
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $gateway = PaymentGateway::factory()->create(['type' => 'stripe', 'settings' => Server::SETTINGS, 'test_mode' => true]);
    $payment = app(Cashier::class)->request($booking, $gateway, $mode);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * Stripe says this of the session from now on, and the site asks.
 *
 * @param  array<string, mixed>  $session
 */
function stripeSays(PaymentAttempt $attempt, array $session): Payment
{
    test()->stripe->answers['session'] = [$session];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

it('is registered, and holds the contract', function () {
    $forged = Request::create('/', 'POST', server: ['HTTP_STRIPE_SIGNATURE' => Server::signature('{}', secret: 'other')], content: '{}');

    expect(Hata::payments()->types())->toContain('stripe');
    $this->assertPaymentProvider(StripeProvider::class, secrets: ['secret_key', 'webhook_secret'], forged: $forged, settings: Server::SETTINGS);
});

it('takes the currencies it counts as we do, and holds for seven days', function () {
    $provider = new StripeProvider;

    expect($provider->supports('UAH'))->toBeTrue()->and($provider->supports('JPY'))->toBeTrue()
        ->and($provider->supports('ISK'))->toBeFalse()->and($provider->supports('KWD'))->toBeFalse()
        ->and($provider->holdDays())->toBe(7)->and($provider->capturesPart())->toBeTrue()->and($provider->refundsPart())->toBeTrue();
});

it('opens a session, once for as long as it lives', function (PaymentMode $mode, ?string $capture) {
    $this->freezeSecond();
    $attempt = stripeAttempt($mode);
    $step = $this->cashier->start($attempt->payment);

    [$request] = Server::sent('create');
    $back = url('/pay/'.$attempt->payment->token.'/return');

    expect(Server::sent('create'))->toHaveCount(1)
        ->and($request->url())->toBe('https://api.stripe.com/v1/checkout/sessions')
        ->and($request->header('Authorization'))->toBe(['Basic '.base64_encode(Server::KEY.':')])
        ->and($request->header('Stripe-Version'))->toBe(['2026-12-16.endive'])
        ->and($request->header('Idempotency-Key'))->toBe([$attempt->reference])
        ->and($request->data())->toMatchArray([
            'mode' => 'payment',
            'success_url' => $back,
            'cancel_url' => $back,
            'client_reference_id' => $attempt->reference,
            'locale' => 'auto',
            'expires_at' => now()->addHours(23)->timestamp,
        ])
        ->and($request->data()['line_items'])->toBe([['price_data' => ['currency' => 'uah', 'unit_amount' => 10000, 'product_data' => ['name' => 'Booking 7']], 'quantity' => 1]])
        ->and($request->data()['metadata'])->toBe(['reference' => $attempt->reference])
        ->and($request->data()['payment_intent_data']['metadata'])->toBe(['reference' => $attempt->reference])
        ->and($request->data()['payment_intent_data']['capture_method'] ?? null)->toBe($capture)
        ->and($request->data()['payment_method_types'])->toBe(['card'])
        ->and($attempt->external_id)->toBe(Server::SESSION)
        ->and($attempt->expires_at->equalTo(now()->addHours(23)))->toBeTrue()
        ->and($step)->toBeInstanceOf(Redirect::class)->url->toBe('https://checkout.stripe.com/c/pay/cs_test_1');
})->with([
    [PaymentMode::Charge, null],
    [PaymentMode::Hold, 'manual'],
]);

it('is unanswered where no address comes back, and refused where Stripe says no', function (array $answer, string $reason) {
    $this->stripe->answers['create'] = $answer;

    expect(fn () => stripeAttempt())->toThrow(PaymentFailed::class, 'hata::payments.errors.'.$reason);
})->with([
    [[['id' => Server::SESSION]], 'unanswered'],
    [[['url' => 'https://checkout.stripe.com/x']], 'unanswered'],
    [[[], 500], 'unanswered'],
    [[[], 408], 'unanswered'],
    [[['error' => ['code' => 'amount_too_small']], 400], 'refused'],
    [[['error' => []], 401], 'keys'],
]);

it('reads the states', function (?string $intent, string $status, string $paid, AttemptState $state, PaymentState $payment, int $captured = 0) {
    $attempt = stripeAttempt();
    $after = stripeSays($attempt, Server::session($attempt, $intent, $status, $paid));

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)
        ->and($after)->state->toBe($payment)->flag->toBeNull()
        ->and(Server::sent('session')[0]->url())->toBe('https://api.stripe.com/v1/checkout/sessions/'.Server::SESSION.'?expand%5B0%5D=payment_intent.latest_charge');
})->with([
    'held' => ['requires_capture', 'complete', 'unpaid', AttemptState::Held, PaymentState::Held],
    'paid' => ['succeeded', 'complete', 'paid', AttemptState::Paid, PaymentState::Paid, 10000],
    'processing' => ['processing', 'complete', 'unpaid', AttemptState::Pending, PaymentState::Pending],
    'canceled, never held' => ['canceled', 'open', 'unpaid', AttemptState::Pending, PaymentState::Pending],
    'expired' => [null, 'expired', 'unpaid', AttemptState::Expired, PaymentState::Pending],
    'complete, unpaid' => [null, 'complete', 'unpaid', AttemptState::Pending, PaymentState::Pending],
    'open' => [null, 'open', 'unpaid', AttemptState::Pending, PaymentState::Pending],
    'a card declined, the session still open' => ['requires_payment_method', 'open', 'unpaid', AttemptState::Pending, PaymentState::Pending],
]);

it('is paid by a signed notice, once', function () {
    $attempt = stripeAttempt();
    $gateway = $attempt->payment->gateway;
    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded')];
    $object = ['id' => Server::SESSION, 'object' => 'checkout.session', 'metadata' => ['reference' => $attempt->reference]];

    $this->stripe->notify($this, $gateway, $object)->assertOk();
    $this->stripe->notify($this, $gateway, $object)->assertOk();

    expect($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull()
        ->and($attempt->payment->events()->where('type', 'paid')->count())->toBe(1);
});

it('finds the attempt however the notice names it', function (array $object) {
    $attempt = stripeAttempt();
    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded')];
    $object = array_map(fn (mixed $value): mixed => $value === 'REFERENCE' ? $attempt->reference : $value, $object);

    $this->stripe->notify($this, $attempt->payment->gateway, $object, 'charge.refunded')->assertOk();

    expect($attempt->payment->refresh()->state)->toBe(PaymentState::Paid);
})->with([
    'by client_reference_id' => [['object' => 'checkout.session', 'client_reference_id' => 'REFERENCE']],
    'by the intent' => [['object' => 'refund', 'payment_intent' => Server::INTENT]],
]);

it('refuses a notice that is not proven', function (Closure $signature, array $settings = Server::SETTINGS) {
    $attempt = stripeAttempt();
    $gateway = $attempt->payment->gateway;
    $gateway->update(['settings' => $settings]);
    $object = ['metadata' => ['reference' => $attempt->reference]];
    $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => $object]]);

    $this->stripe->notify($this, $gateway, $object, signature: $signature($body))->assertForbidden();

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending);
})->with([
    'a wrong secret' => [fn (string $body) => Server::signature($body, secret: 'other')],
    'too old' => [fn (string $body) => Server::signature($body, now()->timestamp - 301)],
    'no signature' => [fn (string $body) => ''],
    'no secret stored' => [fn (string $body) => Server::signature($body, secret: ''), ['secret_key' => Server::KEY]],
]);

it('answers a notice about nothing of ours, and writes nothing', function (array $object) {
    $attempt = stripeAttempt();
    $this->stripe->answers['sessions'] = [['data' => [['id' => 'cs_somebody_else']]]];

    $this->stripe->notify($this, $attempt->payment->gateway, $object)->assertOk();

    expect($attempt->payment->events()->count())->toBe(2);
})->with([
    'an unknown reference' => [['metadata' => ['reference' => 'nobody']]],
    'somebody else\'s intent' => [['payment_intent' => 'pi_other']],
    'no payment at all' => [['object' => 'customer']],
]);

it('asks to be told again when Stripe does not answer about it', function (int $status) {
    $attempt = stripeAttempt();
    $this->stripe->answers['session'] = [[], $status];

    $this->stripe->notify($this, $attempt->payment->gateway, ['metadata' => ['reference' => $attempt->reference]])->assertStatus(503);
})->with([500, 404]);

it('takes a part of a held sum', function () {
    $attempt = stripeAttempt(PaymentMode::Hold);
    $payment = stripeSays($attempt, Server::session($attempt, 'requires_capture', paid: 'unpaid'));
    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded', received: 4000)];

    $this->cashier->capture($payment, 4000, null);

    [$request] = Server::sent('capture');

    expect($request->url())->toBe('https://api.stripe.com/v1/payment_intents/'.Server::INTENT.'/capture')
        ->and($request->data())->toBe(['amount_to_capture' => 4000])
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(4000)->flag->toBeNull()->operation->toBeNull();
});

it('releases a held sum', function () {
    $attempt = stripeAttempt(PaymentMode::Hold);
    $payment = stripeSays($attempt, Server::session($attempt, 'requires_capture', paid: 'unpaid'));
    $this->stripe->answers['session'] = [Server::session($attempt, 'canceled', paid: 'unpaid')];

    $this->cashier->release($payment, null);

    expect(Server::sent('release')[0]->url())->toBe('https://api.stripe.com/v1/payment_intents/'.Server::INTENT.'/cancel')
        ->and($payment->state)->toBe(PaymentState::Released);
});

it('keeps a refund open while Stripe works on it', function (int $counted) {
    $attempt = stripeAttempt();
    $payment = stripeSays($attempt, Server::session($attempt, 'succeeded'));
    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded', refunded: $counted)];
    $this->stripe->answers['refunds'] = [['data' => [['amount' => 3000, 'status' => 'pending']]]];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    expect(Server::sent('refund')[0]->data())->toBe(['payment_intent' => Server::INTENT, 'amount' => 3000])
        ->and($payment->refresh())->operation->toBe(PaymentOperation::Refund)->refunded_amount->toBe(0);

    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded', refunded: 3000)];
    $this->stripe->answers['refunds'] = [['data' => [['amount' => 3000, 'status' => 'succeeded'], ['amount' => 100, 'status' => 'failed']]]];
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(3000)->flag->toBeNull()
        ->and(Server::sent('refunds')[0]->data())->toBe(['payment_intent' => Server::INTENT, 'limit' => 100]);
})->with(['counted on the charge' => 3000, 'not counted yet' => 0]);

it('ends a refund Stripe refused, and keeps one it did not answer', function (array $answer, bool $open) {
    $attempt = stripeAttempt();
    $payment = stripeSays($attempt, Server::session($attempt, 'succeeded'));
    $this->stripe->answers['refund'] = $answer;

    expect(fn () => $this->cashier->refund($payment, 1000, null))->toThrow(PaymentFailed::class)
        ->and($payment->refresh()->operation !== null)->toBe($open);
})->with([
    [[['error' => ['code' => 'charge_already_refunded']], 400], false],
    [[['error' => []], 409], true],
    [[[], 500], true],
]);

it('expires the session of a cancelled payment', function () {
    $attempt = stripeAttempt();

    $this->cashier->cancel($attempt->payment, null);

    expect(Server::sent('expire')[0]->url())->toBe('https://api.stripe.com/v1/checkout/sessions/'.Server::SESSION.'/expire');
});

it('checks the key', function () {
    $provider = new StripeProvider;
    $provider->check([...Server::SETTINGS, 'test_mode' => true]);
    expect(Server::sent('balance'))->toHaveCount(1);

    // a restricted key may not read the balance
    $this->stripe->answers['balance'] = [['error' => []], 403];
    $provider->check([...Server::SETTINGS, 'test_mode' => true]);

    $this->stripe->answers['balance'] = [['error' => []], 401];
    expect(fn () => $provider->check([...Server::SETTINGS, 'test_mode' => true]))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
});

it('calls nothing with a key of the other mode', function (bool $test, string $key) {
    $gateway = PaymentGateway::factory()->create(['type' => 'stripe', 'settings' => ['secret_key' => $key], 'test_mode' => $test]);
    $payment = $this->cashier->create($gateway, 10000, 'UAH', 'x', PaymentMode::Charge, 'en', null);

    expect(fn () => $this->cashier->start($payment))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys')
        ->and(fn () => (new StripeProvider)->check($gateway->providerSettings()))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
    Http::assertNothingSent();
})->with([
    [false, 'sk_test_x'],
    [false, 'rk_test_x'],
    [true, 'sk_live_x'],
    [true, 'rk_live_x'],
]);

it('takes a notice sent to another gateway of the same account for heard', function () {
    $attempt = stripeAttempt();
    $other = PaymentGateway::factory()->create(['type' => 'stripe', 'settings' => Server::SETTINGS, 'test_mode' => true]);
    $this->stripe->answers['session'] = [Server::session($attempt, 'succeeded')];

    $this->stripe->notify($this, $other, ['metadata' => ['reference' => $attempt->reference]])->assertOk();

    expect($attempt->payment->refresh()->state)->toBe(PaymentState::Pending)->and($attempt->payment->events()->count())->toBe(2);
});
