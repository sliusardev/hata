<?php

use App\Models\Booking;
use Carbon\Carbon;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptRequest;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\MonobankProvider;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentLine;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Payments\Redirect;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\MonobankServer;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->mono = new MonobankServer;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 at monobank.
 *
 * @param  array<string, mixed>  $settings
 */
function monoAttempt(PaymentMode $mode = PaymentMode::Charge, array $settings = []): PaymentAttempt
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $gateway = PaymentGateway::factory()->create(['type' => 'monobank', 'settings' => ['token' => MonobankServer::TOKEN, ...$settings]]);
    $payment = app(Cashier::class)->request($booking, $gateway, $mode);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * monobank says this of the invoice from now on, and the site asks.
 */
function monoSays(PaymentAttempt $attempt, string $status, mixed ...$more): Payment
{
    test()->mono->answers['invoice/status'] = [MonobankServer::invoice($attempt, $status, ...$more)];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

it('is registered, and holds the contract', function () {
    $forged = Request::create('/', 'POST', content: '{}');
    $forged->headers->set('X-Sign', base64_encode('forged'));

    expect(Hata::payments()->types()[0])->toBe('monobank');
    $this->assertPaymentProvider(MonobankProvider::class, secrets: ['token'], forged: $forged, settings: ['token' => MonobankServer::TOKEN]);
});

it('takes hryvnia alone, and holds for nine days', function () {
    $provider = new MonobankProvider;

    expect($provider->supports('UAH'))->toBeTrue()->and($provider->supports('EUR'))->toBeFalse()
        ->and($provider->holdDays())->toBe(9)->and($provider->capturesPart())->toBeTrue()->and($provider->refundsPart())->toBeTrue();
});

it('opens an invoice', function (PaymentMode $mode, string $type) {
    $this->freezeSecond();
    $attempt = monoAttempt($mode);

    expect(MonobankServer::sent('invoice/create'))->toBe([[
        'amount' => 10000,
        'ccy' => 980,
        'paymentType' => $type,
        'redirectUrl' => url('/pay/'.$attempt->payment->token.'/return'),
        'webHookUrl' => url('/pay/notify/'.$attempt->payment->gateway->key),
        'validity' => 86400,
        'merchantPaymInfo' => ['reference' => $attempt->reference, 'destination' => 'Booking 7'],
    ]])
        ->and($attempt->external_id)->toBe('p2_1')
        ->and($attempt->expires_at->equalTo(now()->addDay()))->toBeTrue()
        ->and($attempt->nextStep())->toBeInstanceOf(Redirect::class)->url->toBe('https://pay.mbnk.biz/p2_1');
    Http::assertSent(fn ($request) => $request->hasHeader('X-Token', MonobankServer::TOKEN) && $request->method() === 'POST');
})->with([[PaymentMode::Charge, 'debit'], [PaymentMode::Hold, 'hold']]);

it('sends the goods for a receipt where the switch is on', function () {
    $attempt = monoAttempt(settings: [PaymentGateway::SEND_LINES => true]);

    expect(MonobankServer::sent('invoice/create')[0]['merchantPaymInfo']['basketOrder'])->toBe([
        ['name' => 'Booking 7', 'qty' => 1, 'sum' => 10000, 'total' => 10000, 'code' => 'B-'.$attempt->payment->subject_id],
    ]);
});

it('makes each line of a receipt add up to its sum', function () {
    (new MonobankProvider)->start(new AttemptRequest('ref1', 1000, 'UAH', PaymentMode::Charge, 'Order', [
        new PaymentLine('Tea', 2, 300, 500, 'T1', '7'),
        new PaymentLine('Cups', 3, 200, 500, tax: 'A'),
    ], 'uk', null, null, 'https://site.test/r', 'https://site.test/n'), ['token' => 't']);

    [$tea, $cups] = MonobankServer::sent('invoice/create')[0]['merchantPaymInfo']['basketOrder'];

    expect($tea)->toBe(['name' => 'Tea', 'qty' => 2, 'sum' => 250, 'total' => 500, 'code' => 'T1', 'tax' => [7]])
        ->and($cups)->toMatchArray(['name' => 'Cups × 3', 'qty' => 1, 'sum' => 500, 'total' => 500])
        ->and($cups['code'])->toHaveLength(32)
        ->and($cups)->not->toHaveKey('tax');
});

it('says why no invoice was opened, without the token', function (array $answer, string $reason) {
    $this->mono->answers['invoice/create'] = $answer;

    expect(fn () => monoAttempt())->toThrow(PaymentFailed::class, "hata::payments.errors.{$reason}")
        ->and(PaymentAttempt::query()->sole()->state)->toBe(AttemptState::Failed);
})->with([
    'a wrong token' => [[['errCode' => 'FORBIDDEN', 'errText' => 'forbidden'], 403], 'keys'],
    'a refusal' => [[['errCode' => 'BAD_REQUEST', 'errText' => 'x'], 400], 'refused'],
    'a failure' => [[['errCode' => 'INTERNAL_ERROR'], 500], 'unanswered'],
    'no address' => [[['invoiceId' => 'p2_1'], 200], 'unanswered'],
]);

it('reads the states of a charge', function (string $status, AttemptState $state, PaymentState $payment, array $more = [], int $captured = 0, int $refunded = 0) {
    $attempt = monoAttempt();
    $after = monoSays($attempt, $status, ...$more);

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)->refunded_amount->toBe($refunded)
        ->and($after)->state->toBe($payment)->flag->toBe($refunded > 0 ? PaymentFlag::Unasked : null);
})->with([
    ['created', AttemptState::Pending, PaymentState::Pending],
    ['processing', AttemptState::Pending, PaymentState::Pending],
    ['success', AttemptState::Paid, PaymentState::Paid, ['finalAmount' => 10000], 10000],
    'no final sum' => ['success', AttemptState::Paid, PaymentState::Paid, [], 10000],
    'returned in part before we knew' => ['success', AttemptState::Paid, PaymentState::Paid, ['finalAmount' => 7000, 'cancelList' => [['status' => 'success', 'amount' => 3000], ['status' => 'failure', 'amount' => 500]]], 10000, 3000],
    ['failure', AttemptState::Failed, PaymentState::Pending, ['errCode' => '59']],
    ['expired', AttemptState::Expired, PaymentState::Pending],
    ['reversed', AttemptState::Paid, PaymentState::Paid, ['finalAmount' => 0, 'cancelList' => [['status' => 'success', 'amount' => 10000]]], 10000, 10000],
    'reversed, no list' => ['reversed', AttemptState::Paid, PaymentState::Paid, ['finalAmount' => 0], 10000, 10000],
]);

it('keeps the code of a refusal, and no word of the card', function () {
    $attempt = monoAttempt();
    monoSays($attempt, 'failure', errCode: '59', failureReason: 'CVV', paymentInfo: ['maskedPan' => '444403******1902']);

    expect($attempt->payment->events()->latest('id')->first()->code)->toBe('59')
        ->and(json_encode(DB::table('payment_attempts')->get()))->not->toContain('444403');
});

it('reads the end of a hold', function (string $status) {
    $attempt = monoAttempt(PaymentMode::Hold);
    $payment = monoSays($attempt, 'hold');
    expect($payment)->state->toBe(PaymentState::Held)
        ->and($payment->held_until->equalTo(Carbon::parse('2026-12-29T10:00:00Z')->addDays(9)))->toBeTrue();

    $after = monoSays($attempt, $status, finalAmount: 0, modifiedDate: '2026-12-29T11:00:00Z');

    expect($attempt->refresh()->state)->toBe(AttemptState::Released)->and($after->state)->toBe(PaymentState::Released);
})->with(['reversed', 'expired']);

it('leaves out an older message', function () {
    $attempt = monoAttempt(PaymentMode::Hold);
    monoSays($attempt, 'hold');

    $this->mono->notify($this, $attempt->payment->gateway, MonobankServer::invoice($attempt, 'reversed', modifiedDate: '2026-12-29T09:30:00Z'))->assertOk();

    expect($attempt->refresh()->state)->toBe(AttemptState::Held);
});

it('flags another sum and another currency', function (array $more) {
    expect(monoSays(monoAttempt(), 'success', ...$more))->state->toBe(PaymentState::Pending)->flag->toBe(PaymentFlag::Mismatch);
})->with([[['amount' => 5000, 'finalAmount' => 5000]], [['ccy' => 840]]]);

it('takes a held sum, a part of it with the goods', function () {
    $attempt = monoAttempt(PaymentMode::Hold, [PaymentGateway::SEND_LINES => true]);
    $payment = monoSays($attempt, 'hold');
    $this->mono->answers['invoice/status'] = [MonobankServer::invoice($attempt, 'success', finalAmount: 6000)];

    $this->cashier->capture($payment, 6000, null);

    [$sent] = MonobankServer::sent('invoice/finalize');
    expect($sent)->toMatchArray(['invoiceId' => 'p2_1', 'amount' => 6000])
        ->and($sent['items'][0])->toMatchArray(['name' => 'Booking 7', 'qty' => 1, 'sum' => 6000])->not->toHaveKey('total')
        ->and($payment)->state->toBe(PaymentState::Paid)->captured_amount->toBe(6000)->operation->toBeNull();
});

it('takes the whole held sum', function () {
    $attempt = monoAttempt(PaymentMode::Hold);
    $payment = monoSays($attempt, 'hold');
    $this->mono->answers['invoice/status'] = [MonobankServer::invoice($attempt, 'processing', modifiedDate: '2026-12-29T11:00:00Z')];

    $this->cashier->capture($payment, null, null);
    $this->travel(20)->minutes();
    $this->cashier->refresh($payment, null);

    expect(MonobankServer::sent('invoice/finalize'))->toBe([['invoiceId' => 'p2_1', 'amount' => 10000]])
        ->and($payment)->state->toBe(PaymentState::Held)->operation->toBe(PaymentOperation::Capture);
});

it('releases a held sum', function () {
    $attempt = monoAttempt(PaymentMode::Hold);
    $payment = monoSays($attempt, 'hold');
    $this->mono->answers['invoice/status'] = [MonobankServer::invoice($attempt, 'reversed')];

    $this->cashier->release($payment, null);

    expect(MonobankServer::sent('invoice/cancel'))->toBe([['invoiceId' => 'p2_1']])->and($payment->state)->toBe(PaymentState::Released);
});

it('refunds a part, open until monobank has done it, and then the rest', function () {
    $attempt = monoAttempt();
    $payment = monoSays($attempt, 'success', finalAmount: 10000);
    $this->mono->answers['invoice/status'] = [MonobankServer::invoice($attempt, 'success', finalAmount: 10000, cancelList: [['status' => 'processing', 'amount' => 3000]])];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(20)->minutes();
    $this->cashier->refresh($payment, null);
    expect($payment)->operation->toBe(PaymentOperation::Refund)->refunded_amount->toBe(0);

    monoSays($attempt, 'success', finalAmount: 7000, cancelList: [['status' => 'success', 'amount' => 3000]]);
    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(3000)->captured_amount->toBe(10000);

    $this->cashier->refund($payment, 7000, null);
    expect(MonobankServer::sent('invoice/cancel'))->toBe([['invoiceId' => 'p2_1', 'amount' => 3000], ['invoiceId' => 'p2_1', 'amount' => 7000]]);
});

it('refunds the whole sum without naming it, and sends the goods with it', function () {
    $attempt = monoAttempt(settings: [PaymentGateway::SEND_LINES => true]);
    $payment = monoSays($attempt, 'success');

    $this->cashier->refund($payment, 10000, null);

    [$sent] = MonobankServer::sent('invoice/cancel');
    expect($sent)->not->toHaveKey('amount')->and($sent['items'][0]['sum'])->toBe(10000);
});

it('ends a refund monobank refused, and keeps one it did not answer', function (array $answer, bool $open) {
    $attempt = monoAttempt();
    $payment = monoSays($attempt, 'success');
    $this->mono->answers['invoice/cancel'] = $answer;

    expect(fn () => $this->cashier->refund($payment, 1000, null))->toThrow(PaymentFailed::class)
        ->and($payment->refresh()->operation !== null)->toBe($open);
})->with([
    [[['status' => 'failure']], false],
    [[['errCode' => 'BAD_REQUEST'], 400], false],
    [[['errCode' => 'TMR'], 429], false],
    [[['errCode' => 'INTERNAL_ERROR'], 500], true],
]);

it('keeps a refund open when the connection broke, and shows no address', function () {
    $payment = monoSays(monoAttempt(), 'success');
    Http::swap(new Factory);
    Http::fake(fn () => throw new ConnectionException('https://api.monobank.ua secret'));

    expect(fn () => $this->cashier->refund($payment, 1000, null))->toThrow(PaymentFailed::class, 'hata::payments.errors.unanswered')
        ->and($payment->refresh()->operation)->toBe(PaymentOperation::Refund);
});

it('withdraws an invoice, and asks no more of one monobank has forgotten', function () {
    $attempt = monoAttempt();
    $payment = $this->cashier->cancel($attempt->payment, null);

    expect(MonobankServer::sent('invoice/remove'))->toBe([['invoiceId' => 'p2_1']])
        ->and($this->cashier->refresh($payment, null)->state)->toBe(PaymentState::Cancelled);
});

it('asks for an invoice by its id', function () {
    monoSays(monoAttempt(), 'created');

    Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === 'https://api.monobank.ua/api/merchant/invoice/status?invoiceId=p2_1');
});

it('checks the token', function () {
    $provider = new MonobankProvider;
    $provider->check(['token' => 't']);
    expect(MonobankServer::sent('merchant/details'))->toHaveCount(1);

    $this->mono->answers['merchant/details'] = [['errCode' => 'FORBIDDEN'], 403];
    expect(fn () => $provider->check(['token' => 't']))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
});
