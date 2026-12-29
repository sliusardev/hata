<?php

use App\Models\Booking;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Payments\Redirect;
use Hata\Payments\WayForPayProvider;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\WayForPayServer as Server;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->wfp = new Server;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 at WayForPay.
 */
function wfpAttempt(PaymentMode $mode = PaymentMode::Charge): PaymentAttempt
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $gateway = PaymentGateway::factory()->create(['type' => 'wayforpay', 'settings' => Server::SETTINGS]);
    $payment = app(Cashier::class)->request($booking, $gateway, $mode);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * WayForPay says this of the order from now on, and the site asks.
 */
function wfpSays(PaymentAttempt $attempt, string $status, mixed ...$more): Payment
{
    test()->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, $status, ...$more)];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

it('is registered, and holds the contract', function () {
    $forged = Request::create('/', 'POST', content: json_encode(['merchantAccount' => Server::ACCOUNT, 'merchantSignature' => 'forged']));

    expect(Hata::payments()->types())->toContain('wayforpay');
    $this->assertPaymentProvider(WayForPayProvider::class, secrets: ['secret_key'], forged: $forged, settings: Server::SETTINGS);
});

it('takes hryvnia alone, and holds for twenty days', function () {
    $provider = new WayForPayProvider;

    expect($provider->supports('UAH'))->toBeTrue()->and($provider->supports('EUR'))->toBeFalse()
        ->and($provider->holdDays())->toBe(20)->and($provider->capturesPart())->toBeTrue()->and($provider->refundsPart())->toBeTrue();
});

it('opens an order, once for as long as it lives', function (PaymentMode $mode, string $type, array $hold) {
    $this->freezeSecond();
    $attempt = wfpAttempt($mode);
    $step = $this->cashier->start($attempt->payment);

    [$sent] = Server::sent('purchase');
    $host = parse_url(url('/'), PHP_URL_HOST);

    expect(Server::sent('purchase'))->toHaveCount(1)
        ->and($sent)->toMatchArray([
            'merchantAccount' => Server::ACCOUNT,
            'merchantDomainName' => $host,
            'merchantTransactionSecureType' => 'AUTO',
            'merchantTransactionType' => $type,
            'apiVersion' => '1',
            'orderReference' => $attempt->reference,
            'orderDate' => (string) now()->timestamp,
            'amount' => '100.00',
            'currency' => 'UAH',
            'productName' => ['Booking 7'],
            'productCount' => ['1'],
            'productPrice' => ['100.00'],
            'returnUrl' => url('/pay/'.$attempt->payment->token.'/return'),
            'serviceUrl' => url('/pay/notify/'.$attempt->payment->gateway->key),
            'orderLifetime' => '86400',
            'merchantSignature' => Server::sign([Server::ACCOUNT, $host, $attempt->reference, now()->timestamp, '100.00', 'UAH', 'Booking 7', 1, '100.00']),
            ...$hold,
        ])
        ->and(array_key_exists('holdTimeout', $sent))->toBe($hold !== [])
        ->and(Http::recorded()[0][0]->url())->toBe('https://secure.wayforpay.com/pay?behavior=offline')
        ->and($attempt->expires_at->equalTo(now()->addDay()))->toBeTrue()
        ->and($step)->toBeInstanceOf(Redirect::class)->url->toBe('https://secure.wayforpay.com/page?vkh=1');
})->with([
    [PaymentMode::Charge, 'SALE', []],
    [PaymentMode::Hold, 'AUTH', ['holdTimeout' => '1728000']],
]);

it('is unanswered where no address comes back', function (array $answer) {
    $this->wfp->answers['purchase'] = $answer;

    expect(fn () => wfpAttempt())->toThrow(PaymentFailed::class, 'hata::payments.errors.unanswered');
})->with([
    [[['reasonCode' => 1113]]],
    [[[], 500]],
]);

it('is paid by a notice, once, and answers it', function () {
    $this->freezeSecond();
    $attempt = wfpAttempt();
    $gateway = $attempt->payment->gateway;

    $answer = $this->wfp->notify($this, $gateway, Server::order($attempt, 'Approved'))->assertOk();
    $this->wfp->notify($this, $gateway, Server::order($attempt, 'Approved'))->assertOk();
    $time = now()->timestamp;

    expect($answer->json())->toBe(['orderReference' => $attempt->reference, 'status' => 'accept', 'time' => $time, 'signature' => Server::sign([$attempt->reference, 'accept', $time])])
        ->and($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull()
        ->and($attempt->payment->events()->where('type', 'paid')->count())->toBe(1)
        ->and(json_encode(DB::table('payment_attempts')->get()))->not->toContain('8217');
});

it('refuses a notice that is not proven', function (array $more) {
    $attempt = wfpAttempt();

    $this->wfp->notify($this, $attempt->payment->gateway, [...Server::order($attempt, 'Approved'), ...$more])->assertForbidden();

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending);
})->with([
    'a wrong signature' => [['merchantSignature' => 'x']],
    'a changed sum' => [['amount' => 1]],
    'another merchant' => [['merchantAccount' => 'other', 'merchantSignature' => Server::sign(['other'])]],
]);

it('reads the sum however it is written', function (int|float|string $amount) {
    $attempt = wfpAttempt();

    $this->wfp->notify($this, $attempt->payment->gateway, Server::order($attempt, 'Approved', amount: $amount))->assertOk();

    expect($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000);
})->with([100, 100.0, '100.00']);

it('reads the states of a charge', function (string $status, AttemptState $state, PaymentState $payment, array $more = [], int $captured = 0, int $refunded = 0) {
    $attempt = wfpAttempt();
    $after = wfpSays($attempt, $status, ...$more);

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)->refunded_amount->toBe($refunded)
        ->and($after)->state->toBe($payment)->flag->toBe($refunded > 0 ? PaymentFlag::Unasked : null);
})->with([
    ['inProcessing', AttemptState::Pending, PaymentState::Pending],
    'as the service writes it' => ['InProcessing', AttemptState::Pending, PaymentState::Pending, ['reasonCode' => 1131]],
    ['Pending', AttemptState::Pending, PaymentState::Pending],
    ['Approved', AttemptState::Paid, PaymentState::Paid, [], 10000],
    'returned in part before we knew' => ['Approved', AttemptState::Paid, PaymentState::Paid, ['refundAmount' => 30], 10000, 3000],
    ['Declined', AttemptState::Failed, PaymentState::Pending, ['reasonCode' => 1101]],
    ['Expired', AttemptState::Expired, PaymentState::Pending],
    ['Refunded', AttemptState::Paid, PaymentState::Paid, ['refundAmount' => 100], 10000, 10000],
    'refunded, no sum told yet' => ['Voided', AttemptState::Paid, PaymentState::Paid, [], 10000],
    'refunded, the sum not counted yet' => ['Refunded', AttemptState::Paid, PaymentState::Paid, ['refundAmount' => 0], 10000],
    'in another case' => ['refunded', AttemptState::Paid, PaymentState::Paid, ['refundAmount' => 100], 10000, 10000],
    ['SomethingNew', AttemptState::Pending, PaymentState::Pending],
]);

it('reads the end of a hold', function (string $status) {
    $attempt = wfpAttempt(PaymentMode::Hold);
    expect(wfpSays($attempt, 'WaitingAuthComplete')->state)->toBe(PaymentState::Held);

    $after = wfpSays($attempt, $status);

    expect($attempt->refresh()->state)->toBe(AttemptState::Released)->and($after->state)->toBe(PaymentState::Released);
})->with(['Voided', 'Refunded', 'Expired']);

it('takes a part of a held sum, however the sum is told after', function (int $reported) {
    $attempt = wfpAttempt(PaymentMode::Hold);
    $payment = wfpSays($attempt, 'WaitingAuthComplete');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Approved', amount: $reported)];

    $this->cashier->capture($payment, 4000, null);

    expect(Server::sent('SETTLE'))->toBe([[
        'transactionType' => 'SETTLE', 'apiVersion' => 1, 'merchantAccount' => Server::ACCOUNT, 'orderReference' => $attempt->reference,
        'amount' => '40.00', 'currency' => 'UAH', 'merchantSignature' => Server::sign([Server::ACCOUNT, $attempt->reference, '40.00', 'UAH']),
    ]])
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(4000)->flag->toBeNull()->operation->toBeNull();
})->with([40, 100]);

it('releases a held sum', function () {
    $attempt = wfpAttempt(PaymentMode::Hold);
    $payment = wfpSays($attempt, 'WaitingAuthComplete');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Voided')];

    $this->cashier->release($payment, null);

    expect(Server::sent('REFUND')[0])->toMatchArray(['amount' => '100.00', 'comment' => 'Booking 7', 'merchantSignature' => Server::sign([Server::ACCOUNT, $attempt->reference, '100.00', 'UAH'])])
        ->and($payment->state)->toBe(PaymentState::Released);
});

it('refunds a part', function () {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Approved', refundAmount: 30)];

    $this->cashier->refund($payment, 3000, null);

    expect(Server::sent('REFUND')[0]['amount'])->toBe('30.00')
        ->and($payment)->state->toBe(PaymentState::Paid)->refunded_amount->toBe(3000)->operation->toBeNull()->flag->toBeNull();
});

it('asks how much went back when the notice does not say', function () {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Approved', refundAmount: 30)];

    $this->wfp->notify($this, $payment->gateway, Server::order($attempt, 'Refunded', amount: 30))->assertOk();

    expect($payment->refresh())->refunded_amount->toBe(3000)->flag->toBe(PaymentFlag::Unasked);
});

it('says of an order it does not know that nothing happened', function () {
    $attempt = wfpAttempt();

    expect($this->cashier->refresh($attempt->payment, null)->state)->toBe(PaymentState::Pending)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Pending);

    $payment = $this->cashier->cancel($attempt->payment, null);

    expect($this->cashier->refresh($payment, null)->state)->toBe(PaymentState::Cancelled)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Cancelled);
});

it('ends a refund WayForPay refused, and keeps one it did not answer', function (array $answer, bool $open) {
    $payment = wfpSays(wfpAttempt(), 'Approved');
    $this->wfp->answers['REFUND'] = $answer;

    expect(fn () => $this->cashier->refund($payment, 1000, null))->toThrow(PaymentFailed::class)
        ->and($payment->refresh()->operation !== null)->toBe($open);
})->with([
    [[['transactionStatus' => 'Declined', 'reasonCode' => 1123]], false],
    [[['reasonCode' => 1113]], false],
    [[['reasonCode' => 1131]], true],
    [[[], 500], true],
    [[[]], true],
]);

it('keeps a refund open when the connection broke', function () {
    $payment = wfpSays(wfpAttempt(), 'Approved');
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('https://api.wayforpay.com secret'));

    expect(fn () => $this->cashier->refund($payment, 1000, null))->toThrow(PaymentFailed::class, 'hata::payments.errors.unanswered')
        ->and($payment->refresh()->operation)->toBe(PaymentOperation::Refund);
});

it('checks the keys', function () {
    $provider = new WayForPayProvider;
    $provider->check(Server::SETTINGS);
    expect(Server::sent('CHECK_STATUS'))->toHaveCount(1);

    $this->wfp->answers['CHECK_STATUS'] = [['reason' => 'Invalid signature', 'reasonCode' => 1113]];
    expect(fn () => $provider->check(Server::SETTINGS))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
});

it('never takes an accepted refund for a refusal', function (array $answer) {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');
    $this->wfp->answers['REFUND'] = [$answer];
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Approved')];

    rescue(fn () => $this->cashier->refund($payment, 3000, null), report: false);
    $this->travel(20)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh()->operation)->toBe(PaymentOperation::Refund)
        ->and($payment->events()->where('type', 'refund_refused')->count())->toBe(0);
})->with([
    'the example of the documents' => [['transactionStatus' => 'refunded', 'reasonCode' => 1100, 'reason' => 'ok']],
    'ok' => [['transactionStatus' => 'Approved', 'reasonCode' => 1100]],
    'waits for the balance' => [['transactionStatus' => 'Declined', 'reasonCode' => 1138]],
    'under check' => [['transactionStatus' => 'Pending', 'reasonCode' => 1134]],
    'in process' => [['transactionStatus' => 'InProcessing', 'reasonCode' => 1132]],
]);

it('believes that nothing went back once it is told how much did', function () {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Approved', refundAmount: 0)];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(20)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(0);
});

it('records a part as a part where the total is not told', function () {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');
    $this->wfp->answers['CHECK_STATUS'] = [Server::order($attempt, 'Refunded', refundAmount: 0)];

    $this->cashier->refund($payment, 3000, null);

    expect($payment)->refunded_amount->toBe(3000)->operation->toBeNull();
});

it('does not believe the refunded sum of a notice, which is not signed', function () {
    $attempt = wfpAttempt();

    $this->wfp->notify($this, $attempt->payment->gateway, Server::order($attempt, 'Approved', refundAmount: 100))->assertOk();

    expect($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->refunded_amount->toBe(0);
});

it('asks to be told again of money gone back that it cannot count yet', function () {
    $attempt = wfpAttempt();
    $payment = wfpSays($attempt, 'Approved');

    $this->wfp->notify($this, $payment->gateway, Server::order($attempt, 'Refunded', amount: 30))->assertStatus(503);

    expect($payment->refresh()->refunded_amount)->toBe(0);
});

it('reads a signature made over the sum as it is written', function (string $written) {
    $attempt = wfpAttempt();
    $order = Server::order($attempt, 'Approved', amount: $written);
    $body = str_replace('"amount":"'.$written.'"', '"amount":'.$written, json_encode($order));

    $this->call('POST', '/pay/notify/'.$attempt->payment->gateway->key, server: ['CONTENT_TYPE' => 'application/json'], content: $body)->assertOk();

    expect($attempt->payment->refresh()->captured_amount)->toBe(10000);
})->with(['100.0', '100.00']);
