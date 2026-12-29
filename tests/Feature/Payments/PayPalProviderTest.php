<?php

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
use Hata\Payments\PayPalProvider;
use Hata\Payments\Redirect;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\PayPalServer as Server;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->paypal = new Server;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 EUR at PayPal.
 */
function paypalAttempt(PaymentMode $mode = PaymentMode::Charge, bool $test = false): PaymentAttempt
{
    $gateway = PaymentGateway::factory()->create(['type' => 'paypal', 'settings' => Server::SETTINGS, 'test_mode' => $test]);
    $payment = app(Cashier::class)->create($gateway, 10000, 'EUR', 'Booking 7', $mode, 'en', null);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * PayPal says this of the order from now on, and the site asks.
 *
 * @param  array<string, mixed>  $order
 */
function paypalSays(PaymentAttempt $attempt, array $order): Payment
{
    test()->paypal->answers['order'] = [$order];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

function paypalReturns(PaymentAttempt $attempt): Payment
{
    return app(Cashier::class)->complete($attempt->payment->refresh(), Request::create('/'));
}

it('calls the sandbox for a test gateway and the live API for a live one, and stores no mode', function (bool $test, string $base) {
    $attempt = paypalAttempt(test: $test);
    $this->paypal->answers['order'] = [Server::order($attempt, 'PAYER_ACTION_REQUIRED')];
    paypalReturns($attempt);
    (new PayPalProvider)->check($attempt->payment->gateway->providerSettings());
    $this->paypal->notify($this, $attempt->payment->gateway, ['custom_id' => $attempt->reference])->assertOk();

    $urls = Http::recorded()->map(fn (array $pair): string => $pair[0]->url());

    expect($urls->filter(fn (string $url): bool => ! str_starts_with($url, $base.'/'))->all())->toBe([])
        ->and($urls)->not->toBeEmpty()
        ->and($attempt->payment->gateway->refresh()->readSettings())->toBe(Server::SETTINGS)
        ->and($attempt->payment->gateway->providerSettings())->toBe([...Server::SETTINGS, 'test_mode' => $test]);
})->with([
    [true, 'https://api-m.sandbox.paypal.com'],
    [false, 'https://api-m.paypal.com'],
]);

it('is registered, and holds the contract', function () {
    $this->paypal->answers['verify'] = [['verification_status' => 'FAILURE']];
    $forged = Request::create('/', 'POST', server: Server::HEADERS, content: Server::event([]));

    expect(Hata::payments()->types())->toContain('paypal');
    $this->assertPaymentProvider(PayPalProvider::class, secrets: ['client_secret'], forged: $forged, settings: Server::SETTINGS);
});

it('takes what PayPal has, and holds for three days', function () {
    $provider = new PayPalProvider;

    expect($provider->supports('EUR'))->toBeTrue()->and($provider->supports('JPY'))->toBeTrue()
        ->and($provider->supports('UAH'))->toBeFalse()->and($provider->supports('HUF'))->toBeFalse()->and($provider->supports('TWD'))->toBeFalse()
        ->and($provider->holdDays())->toBe(3)->and($provider->capturesPart())->toBeTrue()->and($provider->refundsPart())->toBeTrue();
});

it('opens an order, with one token for both', function (PaymentMode $mode, string $intent) {
    $this->freezeSecond();
    $attempt = paypalAttempt($mode);
    $step = $this->cashier->start($attempt->payment);
    paypalAttempt($mode);

    $request = Server::sent('create')[0];
    $back = url('/pay/'.$attempt->payment->token.'/return');

    expect(Server::sent('create'))->toHaveCount(2)
        ->and(Server::sent('token'))->toHaveCount(1)
        ->and(Server::sent('token')[0]->data())->toBe(['grant_type' => 'client_credentials'])
        ->and(Server::sent('token')[0]->header('Authorization'))->toBe(['Basic '.base64_encode('client-hata:secret-hata')])
        ->and($request->header('Authorization'))->toBe(['Bearer token-1'])
        ->and($request->header('PayPal-Request-Id'))->toBe([$attempt->reference])
        ->and($request->data())->toBe([
            'intent' => $intent,
            'purchase_units' => [['custom_id' => $attempt->reference, 'description' => 'Booking 7', 'amount' => ['currency_code' => 'EUR', 'value' => '100.00']]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => $back, 'cancel_url' => $back, 'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED', 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING']]],
        ])
        ->and($attempt->external_id)->toBe(Server::ORDER)
        ->and($attempt->expires_at->equalTo(now()->addHours(3)))->toBeTrue()
        ->and($step)->toBeInstanceOf(Redirect::class)->url->toBe('https://www.paypal.com/checkoutnow?token='.Server::ORDER);
})->with([
    [PaymentMode::Charge, 'CAPTURE'],
    [PaymentMode::Hold, 'AUTHORIZE'],
]);

it('is unanswered or refused where no order comes back', function (array $answer, string $reason) {
    $this->paypal->answers['create'] = $answer;

    expect(fn () => paypalAttempt())->toThrow(PaymentFailed::class, 'hata::payments.errors.'.$reason);
})->with([
    [[['id' => Server::ORDER, 'links' => []]], 'unanswered'],
    [[[], 500], 'unanswered'],
    [[['name' => 'UNPROCESSABLE_ENTITY'], 422], 'refused'],
]);

it('refuses wrong keys', function () {
    $this->paypal->answers['token'] = [['error' => 'invalid_client'], 401];

    expect(fn () => paypalAttempt())->toThrow(PaymentFailed::class, 'hata::payments.errors.keys')
        ->and(fn () => (new PayPalProvider)->check(Server::SETTINGS))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
});

it('asks for a token anew to check the keys', function () {
    paypalAttempt();
    (new PayPalProvider)->check(Server::SETTINGS);

    expect(Server::sent('token'))->toHaveCount(2);
});

it('takes the money the buyer approved when they come back, once', function () {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [Server::order($attempt, 'APPROVED')];
    $this->paypal->answers['capture'] = [Server::order($attempt, captures: [Server::capture()])];

    $payment = paypalReturns($attempt);
    paypalReturns($attempt);

    expect(Server::sent('capture'))->toHaveCount(1)
        ->and(Server::sent('capture')[0]->header('PayPal-Request-Id'))->toBe([$attempt->reference.'-complete'])
        ->and(Server::sent('capture')[0]->body())->toBeIn(['', '{}', '[]'])
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull();
});

it('waits for a buyer who has not approved', function () {
    $attempt = paypalAttempt();

    $payment = paypalReturns($attempt);

    expect(Server::sent('capture'))->toBe([])
        ->and($payment->state)->toBe(PaymentState::Pending)
        ->and($attempt->refresh()->returned_at)->toBeNull();
});

it('lets a declined buyer try again', function () {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [Server::order($attempt, 'APPROVED')];
    $this->paypal->answers['capture'] = [['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'INSTRUMENT_DECLINED']]], 422];

    expect(fn () => paypalReturns($attempt))->toThrow(function (PaymentFailed $failure) {
        expect($failure->providerCode)->toBe('INSTRUMENT_DECLINED')->and($failure->unanswered)->toBeFalse();
    });
    expect($attempt->refresh())->state->toBe(AttemptState::Pending)->returned_at->toBeNull()
        ->and($this->cashier->start($attempt->payment->refresh()))->toBeInstanceOf(Redirect::class);
});

it('reads an order somebody else completed as paid', function () {
    $attempt = paypalAttempt();
    Http::swap(new Factory);
    $calls = 0;
    Http::fake(function ($request) use ($attempt, &$calls) {
        return match (true) {
            str_ends_with($request->url(), '/token') => Http::response(['access_token' => 'token-1', 'expires_in' => 32400]),
            str_ends_with($request->url(), '/capture') => Http::response(['details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]], 422),
            default => Http::response(Server::order($attempt, $calls++ === 0 ? 'APPROVED' : 'COMPLETED', captures: $calls === 1 ? [] : [Server::capture()])),
        };
    });

    expect(paypalReturns($attempt)->state)->toBe(PaymentState::Paid);
});

it('takes no money of an order cancelled or changed before the buyer came back', function (Closure $change) {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [Server::order($attempt, 'APPROVED')];
    $change($attempt->payment);

    paypalReturns($attempt);

    expect(Server::sent('capture'))->toBe([])->and(Server::sent('authorize'))->toBe([]);
})->with([
    'cancelled' => [fn (Payment $payment) => app(Cashier::class)->cancel($payment, null)],
    'another sum' => [fn (Payment $payment) => $payment->update(['amount' => 12000])],
]);

it('reads the states', function (array $captures, array $authorizations, AttemptState $state, PaymentState $payment, int $captured = 0, PaymentMode $mode = PaymentMode::Charge) {
    $attempt = paypalAttempt($mode);
    $after = paypalSays($attempt, Server::order($attempt, captures: $captures, authorizations: $authorizations));

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)
        ->and($after)->state->toBe($payment)->flag->toBeNull();
})->with([
    'captured' => [[Server::capture()], [], AttemptState::Paid, PaymentState::Paid, 10000],
    'capture pending' => [[Server::capture('PENDING')], [], AttemptState::Pending, PaymentState::Pending],
    'capture declined' => [[Server::capture('DECLINED')], [], AttemptState::Failed, PaymentState::Pending],
    'capture failed' => [[Server::capture('FAILED')], [], AttemptState::Failed, PaymentState::Pending],
    'held' => [[], [Server::authorization()], AttemptState::Held, PaymentState::Held, 0, PaymentMode::Hold],
    'hold pending' => [[], [Server::authorization('PENDING')], AttemptState::Pending, PaymentState::Pending, 0, PaymentMode::Hold],
    'hold denied' => [[], [Server::authorization('DENIED')], AttemptState::Failed, PaymentState::Pending, 0, PaymentMode::Hold],
    'hold voided' => [[], [Server::authorization('VOIDED')], AttemptState::Released, PaymentState::Released, 0, PaymentMode::Hold],
    'nothing yet' => [[], [], AttemptState::Pending, PaymentState::Pending],
]);

it('reads an order PayPal does not know', function () {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [['name' => 'RESOURCE_NOT_FOUND'], 404];

    expect($this->cashier->refresh($attempt->payment, null)->state)->toBe(PaymentState::Pending)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Pending);

    $this->travel(4)->hours();
    $this->cashier->refresh($attempt->payment->refresh(), null);

    expect($attempt->refresh()->state)->toBe(AttemptState::Expired);
});

it('reads an order PayPal does not know of a cancelled payment as cancelled', function () {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [['name' => 'RESOURCE_NOT_FOUND'], 404];
    $this->cashier->cancel($attempt->payment, null);

    expect($this->cashier->refresh($attempt->payment->refresh(), null)->state)->toBe(PaymentState::Cancelled)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Cancelled);
});

it('holds what the buyer approved, and takes a part', function () {
    $attempt = paypalAttempt(PaymentMode::Hold);
    $held = Server::order($attempt, authorizations: [Server::authorization()]);
    Http::swap(new Factory);
    $state = 'APPROVED';
    Http::fake(function ($request) use ($attempt, $held, &$state) {
        if (str_ends_with($request->url(), '/token')) {
            return Http::response(['access_token' => 'token-1', 'expires_in' => 32400]);
        }

        if (str_ends_with($request->url(), '/authorize')) {
            $state = 'HELD';
        }

        if (str_ends_with($request->url(), '/authorizations/'.Server::AUTHORIZATION.'/capture')) {
            $state = 'TAKEN';
        }

        return Http::response(match ($state) {
            'APPROVED' => Server::order($attempt, 'APPROVED'),
            'HELD' => $held,
            'TAKEN' => Server::order($attempt, captures: [Server::capture(amount: 4000)], authorizations: [Server::authorization('CAPTURED')]),
        });
    });

    $payment = paypalReturns($attempt);
    expect($payment->state)->toBe(PaymentState::Held);

    $this->cashier->capture($payment, 4000, null);

    [$request] = Server::sent('auth_capture');

    expect($request->data())->toBe(['amount' => ['currency_code' => 'EUR', 'value' => '40.00'], 'final_capture' => true])
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(4000)->flag->toBeNull()->operation->toBeNull();
});

it('releases a held sum', function () {
    $attempt = paypalAttempt(PaymentMode::Hold);
    $payment = paypalSays($attempt, Server::order($attempt, authorizations: [Server::authorization()]));
    $this->paypal->answers['order'] = [Server::order($attempt, authorizations: [Server::authorization('VOIDED')])];

    $this->cashier->release($payment, null);

    expect(Server::sent('void')[0]->url())->toBe('https://api-m.paypal.com/v2/payments/authorizations/'.Server::AUTHORIZATION.'/void')
        ->and($payment)->state->toBe(PaymentState::Released)->operation->toBeNull();
});

it('refunds a part, once PayPal has finished', function () {
    $attempt = paypalAttempt();
    $payment = paypalSays($attempt, Server::order($attempt, captures: [Server::capture()]));
    $pending = [['status' => 'PENDING', 'amount' => Server::amount(3000)]];
    $this->paypal->answers['order'] = [Server::order($attempt, captures: [Server::capture()], refunds: $pending)];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    [$request] = Server::sent('refund');

    expect($request->url())->toBe('https://api-m.paypal.com/v2/payments/captures/'.Server::CAPTURE.'/refund')
        ->and($request->header('PayPal-Request-Id'))->toBe([$attempt->reference.'-refund-0-3000'])
        ->and($request->data())->toBe(['amount' => ['currency_code' => 'EUR', 'value' => '30.00'], 'custom_id' => $attempt->reference])
        ->and($payment->refresh())->operation->toBe(PaymentOperation::Refund)->refunded_amount->toBe(0);

    $this->paypal->answers['order'] = [Server::order($attempt, captures: [Server::capture('PARTIALLY_REFUNDED')], refunds: [['status' => 'COMPLETED', 'amount' => Server::amount(3000)]])];
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(3000)->captured_amount->toBe(10000)->flag->toBeNull();
});

it('reads a refunded capture with no refunds listed as all gone back', function () {
    $attempt = paypalAttempt();
    $payment = paypalSays($attempt, Server::order($attempt, captures: [Server::capture('REFUNDED')]));

    expect($payment)->state->toBe(PaymentState::Paid)->refunded_amount->toBe(10000);
});

it('is paid by a verified notice, which is checked as the very bytes received', function () {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [Server::order($attempt, captures: [Server::capture()])];

    $this->paypal->notify($this, $attempt->payment->gateway, ['custom_id' => $attempt->reference])->assertOk();

    [$request] = Server::sent('verify');

    expect($request->body())->toContain('"webhook_event":'.Server::event(['custom_id' => $attempt->reference]))
        ->and(json_decode($request->body(), true))->toMatchArray([
            'auth_algo' => 'SHA256withRSA', 'cert_url' => 'https://api.paypal.com/cert', 'transmission_id' => 'T-1',
            'transmission_sig' => 'sig', 'transmission_time' => '2026-12-29T10:00:00Z', 'webhook_id' => 'WH-1',
        ])
        ->and($attempt->payment->refresh()->state)->toBe(PaymentState::Paid);
});

it('finds the attempt however the notice names it', function (Closure $resource) {
    $attempt = paypalAttempt();
    $this->paypal->answers['order'] = [Server::order($attempt, captures: [Server::capture()])];

    $this->paypal->notify($this, $attempt->payment->gateway, $resource($attempt))->assertOk();

    expect($attempt->payment->refresh()->state)->toBe(PaymentState::Paid);
})->with([
    'by the unit' => [fn (PaymentAttempt $attempt) => ['purchase_units' => [['custom_id' => $attempt->reference]]]],
    'by the order' => [fn (PaymentAttempt $attempt) => ['supplementary_data' => ['related_ids' => ['order_id' => Server::ORDER]]]],
]);

it('refuses a notice that is not proven', function (array $answer, int $status, ?array $headers = null, array $settings = Server::SETTINGS) {
    $attempt = paypalAttempt();
    $attempt->payment->gateway->update(['settings' => $settings]);
    $this->paypal->answers['verify'] = $answer;

    $this->paypal->notify($this, $attempt->payment->gateway, ['custom_id' => $attempt->reference], headers: $headers)->assertStatus($status);

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending);
})->with([
    'a failure' => [[['verification_status' => 'FAILURE']], 403],
    'no headers' => [[['verification_status' => 'SUCCESS']], 403, []],
    'no webhook id stored' => [[['verification_status' => 'SUCCESS']], 403, null, ['client_id' => 'client-hata', 'client_secret' => 'secret-hata']],
    'PayPal is down' => [[[], 500], 503],
]);

it('asks to be told again when the connection broke', function () {
    $attempt = paypalAttempt();
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('secret'));

    $this->paypal->notify($this, $attempt->payment->gateway, ['custom_id' => $attempt->reference])->assertStatus(503);
});

it('answers a notice about nothing of ours, and writes nothing', function (array $resource) {
    $attempt = paypalAttempt();

    $this->paypal->notify($this, $attempt->payment->gateway, $resource)->assertOk();

    expect($attempt->payment->events()->count())->toBe(2);
})->with([
    [['custom_id' => 'nobody']],
    [['supplementary_data' => ['related_ids' => ['order_id' => 'other']]]],
    [[]],
]);

it('does not believe that nothing was done when an order with money is gone', function (PaymentMode $mode, Closure $order) {
    $attempt = paypalAttempt($mode);
    $payment = paypalSays($attempt, $order($attempt));
    $this->paypal->answers['order'] = [['name' => 'RESOURCE_NOT_FOUND'], 404];

    expect(fn () => $this->cashier->refresh($payment, null))->toThrow(PaymentFailed::class, 'hata::payments.errors.unanswered');
})->with([
    'paid' => [PaymentMode::Charge, fn (PaymentAttempt $attempt) => Server::order($attempt, captures: [Server::capture()])],
    'held' => [PaymentMode::Hold, fn (PaymentAttempt $attempt) => Server::order($attempt, authorizations: [Server::authorization()])],
]);

it('asks for a payment method that pays at once', function () {
    paypalAttempt();

    expect(Server::sent('create')[0]->data()['payment_source']['paypal']['experience_context']['payment_method_preference'])->toBe('IMMEDIATE_PAYMENT_REQUIRED');
});

it('keeps the token unreadable in the cache', function () {
    Cache::spy();

    (new PayPalProvider)->check(Server::SETTINGS);

    Cache::shouldHaveReceived('put')->withArgs(fn (string $key, string $value): bool => $value !== 'token-1' && Crypt::decryptString($value) === 'token-1');
});

it('keeps a capture open while PayPal works on it', function (array $captures, array $authorizations) {
    $attempt = paypalAttempt(PaymentMode::Hold);
    $payment = paypalSays($attempt, Server::order($attempt, authorizations: [Server::authorization()]));
    $this->paypal->answers['order'] = [Server::order($attempt, captures: $captures, authorizations: $authorizations)];

    $this->cashier->capture($payment, 4000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBe(PaymentOperation::Capture)
        ->and($payment->events()->where('type', 'capture_refused')->count())->toBe(0);
})->with([
    'a second capture pending after a declined one' => [[Server::capture('DECLINED', 4000), Server::capture('PENDING', 4000)], [Server::authorization()]],
    'taken, the capture not listed' => [[], [Server::authorization('CAPTURED')]],
    'taken in part, the capture not listed' => [[], [Server::authorization('PARTIALLY_CAPTURED')]],
]);
