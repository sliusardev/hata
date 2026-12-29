<?php

use App\Models\Booking;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\FormPost;
use Hata\Payments\LiqPayProvider;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\LiqPayServer as Server;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->liqpay = new Server;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 at LiqPay.
 */
function liqAttempt(PaymentMode $mode = PaymentMode::Charge): PaymentAttempt
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $gateway = PaymentGateway::factory()->create(['type' => 'liqpay', 'settings' => Server::SETTINGS]);
    $payment = app(Cashier::class)->request($booking, $gateway, $mode);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * LiqPay says this of the order from now on, and the site asks.
 */
function liqSays(PaymentAttempt $attempt, string $status, mixed ...$more): Payment
{
    test()->liqpay->answers['status'] = [Server::order($attempt, $status, ...$more)];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

it('is registered, and holds the contract', function () {
    $forged = Request::create('/', 'POST', ['data' => Server::pack(['public_key' => Server::PUBLIC_KEY])['data'], 'signature' => 'forged']);

    expect(Hata::payments()->types())->toContain('liqpay');
    $this->assertPaymentProvider(LiqPayProvider::class, secrets: ['private_key'], forged: $forged, settings: Server::SETTINGS);
});

it('takes three currencies, holds for seven days and gives back whole sums alone', function () {
    $provider = new LiqPayProvider;

    expect(array_filter(['UAH', 'USD', 'EUR', 'PLN'], $provider->supports(...)))->toBe(['UAH', 'USD', 'EUR'])
        ->and($provider->holdDays())->toBe(7)->and($provider->capturesPart())->toBeTrue()->and($provider->refundsPart())->toBeFalse();
});

it('sends the buyer to the checkout with a signed form, calling nobody', function (PaymentMode $mode, string $action) {
    $this->freezeSecond();
    $attempt = liqAttempt($mode);
    $step = $this->cashier->start($attempt->payment);

    expect($step)->toBeInstanceOf(FormPost::class)->url->toBe('https://www.liqpay.ua/api/3/checkout')
        ->and($step->fields)->toBe(Server::pack(Server::read($step->fields)))
        ->and(Server::read($step->fields))->toBe([
            'version' => 3,
            'public_key' => Server::PUBLIC_KEY,
            'action' => $action,
            'amount' => 100,
            'currency' => 'UAH',
            'description' => 'Booking 7',
            'order_id' => $attempt->reference,
            'language' => $attempt->payment->locale === 'uk' ? 'uk' : 'en',
            'result_url' => url('/pay/'.$attempt->payment->token.'/return'),
            'server_url' => url('/pay/notify/'.$attempt->payment->gateway->key),
            'expired_date' => now()->addDay()->utc()->format('Y-m-d H:i:s'),
            'sender_email' => 'guest@example.com',
        ])
        ->and($attempt->expires_at->equalTo(now()->addDay()))->toBeTrue();
    Http::assertNothingSent();
})->with([[PaymentMode::Charge, 'pay'], [PaymentMode::Hold, 'hold']]);

it('makes a new order once the form is old', function () {
    $attempt = liqAttempt();
    $this->travel(11)->minutes();

    expect(Server::read($this->cashier->start($attempt->payment)->fields)['order_id'])->not->toBe($attempt->reference);
});

it('is paid by a notice, once', function () {
    $attempt = liqAttempt();
    $gateway = $attempt->payment->gateway;

    $this->liqpay->notify($this, $gateway, Server::pack(Server::order($attempt, 'success')))->assertOk();
    $this->liqpay->notify($this, $gateway, Server::pack(Server::order($attempt, 'success')))->assertOk();

    expect($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull()
        ->and($attempt->payment->events()->where('type', 'paid')->count())->toBe(1);
});

it('refuses a notice that is not proven', function (Closure $fields) {
    $attempt = liqAttempt();

    $this->liqpay->notify($this, $attempt->payment->gateway, $fields($attempt))->assertForbidden();

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending);
})->with([
    'a wrong signature' => [fn (PaymentAttempt $attempt) => [...Server::pack(Server::order($attempt, 'success')), 'signature' => 'x']],
    'another shop' => [fn (PaymentAttempt $attempt) => Server::pack(Server::order($attempt, 'success', public_key: 'other'))],
    'nothing' => [fn () => []],
]);

it('reads the sum however it is written', function (int|float|string $amount) {
    $attempt = liqAttempt();

    $this->liqpay->notify($this, $attempt->payment->gateway, Server::pack(Server::order($attempt, 'success', amount: $amount)))->assertOk();

    expect($attempt->payment->refresh()->captured_amount)->toBe(10000);
})->with([100, 100.0, '100.00']);

it('reads the states of a charge', function (string $status, AttemptState $state, PaymentState $payment, array $more = [], int $captured = 0, int $refunded = 0) {
    $attempt = liqAttempt();
    $after = liqSays($attempt, $status, ...$more);

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)->refunded_amount->toBe($refunded)
        ->and($after)->state->toBe($payment)->flag->toBe($refunded > 0 ? PaymentFlag::Unasked : null);
})->with([
    ['success', AttemptState::Paid, PaymentState::Paid, [], 10000],
    ['wait_compensation', AttemptState::Paid, PaymentState::Paid, [], 10000],
    'returned in part before we knew' => ['success', AttemptState::Paid, PaymentState::Paid, ['refund_amount' => 30], 10000, 3000],
    ['failure', AttemptState::Failed, PaymentState::Pending, ['err_code' => 'limit']],
    ['error', AttemptState::Failed, PaymentState::Pending, ['err_code' => '9859']],
    ['try_again', AttemptState::Pending, PaymentState::Pending],
    ['reversed', AttemptState::Paid, PaymentState::Paid, [], 10000, 10000],
    ['wait_reserve', AttemptState::Pending, PaymentState::Pending],
    ['processing', AttemptState::Pending, PaymentState::Pending],
    ['wait_secure', AttemptState::Pending, PaymentState::Pending],
    ['invoice_wait', AttemptState::Pending, PaymentState::Pending],
    ['cash_wait', AttemptState::Pending, PaymentState::Pending],
    ['prepared', AttemptState::Pending, PaymentState::Pending],
    'money taken, the shop not yet verified' => ['wait_accept', AttemptState::Paid, PaymentState::Paid, [], 10000],
    'money taken, held for the delivery' => ['wait_lc', AttemptState::Paid, PaymentState::Paid, [], 10000],
    ['wait_card', AttemptState::Pending, PaymentState::Pending],
    ['wait_sender', AttemptState::Pending, PaymentState::Pending],
    ['wait_qr', AttemptState::Pending, PaymentState::Pending],
    ['3ds_verify', AttemptState::Pending, PaymentState::Pending],
    ['otp_verify', AttemptState::Pending, PaymentState::Pending],
    ['something_new', AttemptState::Pending, PaymentState::Pending],
]);

it('takes a part of a held sum, however the sum is told after', function (int $reported) {
    $attempt = liqAttempt(PaymentMode::Hold);
    $payment = liqSays($attempt, 'hold_wait');
    expect($payment->state)->toBe(PaymentState::Held);
    $this->liqpay->answers['status'] = [Server::order($attempt, 'success', amount: $reported)];

    $this->cashier->capture($payment, 4000, null);

    expect(Server::sent('hold_completion'))->toBe([['version' => 3, 'public_key' => Server::PUBLIC_KEY, 'action' => 'hold_completion', 'order_id' => $attempt->reference, 'amount' => 40]])
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(4000)->flag->toBeNull()->operation->toBeNull();
})->with([40, 100]);

it('releases a held sum', function () {
    $attempt = liqAttempt(PaymentMode::Hold);
    $payment = liqSays($attempt, 'hold_wait');
    $this->liqpay->answers['status'] = [Server::order($attempt, 'reversed')];

    $this->cashier->release($payment, null);

    expect(Server::sent('refund')[0])->toMatchArray(['order_id' => $attempt->reference, 'amount' => 100])
        ->and($payment->state)->toBe(PaymentState::Released);
});

it('gives back the whole sum, and no part', function () {
    $attempt = liqAttempt();
    $payment = liqSays($attempt, 'success');

    expect(fn () => $this->cashier->refund($payment, 3000, null))->toThrow(PaymentFailed::class, 'hata::payments.errors.cannot_refund_part');

    $this->liqpay->answers['status'] = [Server::order($attempt, 'reversed')];
    $this->cashier->refund($payment, 10000, null);

    expect(Server::sent('refund'))->toHaveCount(1)->and($payment)->refunded_amount->toBe(10000)->operation->toBeNull()->flag->toBeNull();
});

it('keeps a part given back in its cabinet', function () {
    $attempt = liqAttempt();
    $payment = liqSays($attempt, 'success');

    $this->liqpay->notify($this, $payment->gateway, Server::pack(Server::order($attempt, 'reversed', refund_amount: 30)))->assertOk();

    expect($payment->refresh())->refunded_amount->toBe(3000)->flag->toBe(PaymentFlag::Unasked);
});

it('keeps a refund open while LiqPay waits for money to give back', function () {
    $attempt = liqAttempt();
    $payment = liqSays($attempt, 'success');
    $this->liqpay->answers['refund'] = [['result' => 'ok', 'wait_amount' => true]];
    $this->liqpay->answers['status'] = [Server::order($attempt, 'wait_reserve')];

    $this->cashier->refund($payment, 10000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment)->operation->toBe(PaymentOperation::Refund)->refunded_amount->toBe(0);
});

it('ends a refund LiqPay refused, and keeps one it did not answer', function (array $answer, bool $open) {
    $payment = liqSays(liqAttempt(), 'success');
    $this->liqpay->answers['refund'] = $answer;

    expect(fn () => $this->cashier->refund($payment, 10000, null))->toThrow(PaymentFailed::class)
        ->and($payment->refresh()->operation !== null)->toBe($open);
})->with([
    [[['result' => 'error', 'err_code' => 'err_refund']], false],
    [[[], 500], true],
    [[[]], true],
]);

it('says of an order it does not know that nothing happened', function () {
    $attempt = liqAttempt();

    expect($this->cashier->refresh($attempt->payment, null)->state)->toBe(PaymentState::Pending)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Pending);

    $payment = $this->cashier->cancel($attempt->payment, null);

    expect($this->cashier->refresh($payment, null)->state)->toBe(PaymentState::Cancelled)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Cancelled);
});

it('checks the keys', function (string $code) {
    $provider = new LiqPayProvider;
    $provider->check(Server::SETTINGS);
    expect(Server::sent('status'))->toHaveCount(1);

    $this->liqpay->answers['status'] = [['result' => 'error', 'status' => 'error', 'err_code' => $code]];
    expect(fn () => $provider->check(Server::SETTINGS))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
})->with(['invalid_signature', 'err_signature', 'public_key_not_found']);

it('keeps a refund open for as long as the order does not show it', function (array $answer) {
    $attempt = liqAttempt();
    $payment = liqSays($attempt, 'success');
    $this->liqpay->answers['refund'] = [$answer];
    $this->liqpay->answers['status'] = [Server::order($attempt, 'success')];

    rescue(fn () => $this->cashier->refund($payment, 10000, null), report: false);
    $this->travel(30)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh()->operation)->toBe(PaymentOperation::Refund);

    // done in its cabinet, if need be
    $this->liqpay->notify($this, $payment->gateway, Server::pack(Server::order($attempt, 'reversed')))->assertOk();

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(10000);
})->with([
    'waits for money to give back' => [['result' => 'ok', 'wait_amount' => true]],
    'accepted' => [['result' => 'ok']],
]);

it('asks about a cancelled order for as long as it can be paid', function () {
    $attempt = liqAttempt();
    $this->cashier->cancel($attempt->payment, null);
    $this->travel(15)->minutes();
    $this->liqpay->answers['status'] = [Server::order($attempt, 'success')];

    $this->artisan('hata:payments-check')->assertSuccessful();

    expect($attempt->refresh()->state)->toBe(AttemptState::Paid);
});

it('writes nothing for a wrong key, though the answer names the order', function () {
    $attempt = liqAttempt();
    $this->liqpay->answers['status'] = [['result' => 'error', 'status' => 'error', 'err_code' => 'invalid_signature', 'order_id' => $attempt->reference]];

    expect(fn () => $this->cashier->refresh($attempt->payment, null))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys')
        ->and($attempt->refresh()->state)->toBe(AttemptState::Pending);
});
