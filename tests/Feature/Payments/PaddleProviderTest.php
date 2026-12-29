<?php

use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\PaddleProvider;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Payments\ProviderView;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\PaddleServer as Server;

uses(RefreshDatabase::class, PaymentProviderContract::class);

beforeEach(function () {
    $this->paddle = new Server;
    $this->cashier = app(Cashier::class);
});

/**
 * A started payment of 100.00 UAH at Paddle.
 *
 * @param  array<string, string>  $settings
 */
function paddleAttempt(array $settings = Server::SETTINGS, bool $test = true, string $locale = 'en'): PaymentAttempt
{
    $gateway = PaymentGateway::factory()->create(['type' => 'paddle', 'settings' => $settings, 'test_mode' => $test]);
    $payment = app(Cashier::class)->create($gateway, 10000, 'UAH', 'An e-book', PaymentMode::Charge, $locale, null);
    app(Cashier::class)->start($payment);

    return $payment->attempts()->sole();
}

/**
 * Paddle says this of the transaction from now on, and the site asks.
 */
function paddleSays(PaymentAttempt $attempt, string $status, array ...$adjustments): Payment
{
    test()->paddle->answers['transaction'] = [Server::transaction($attempt, $status)];
    test()->paddle->answers['adjustments'] = [['data' => $adjustments]];

    return app(Cashier::class)->refresh($attempt->payment, null);
}

it('is registered, and holds the contract', function () {
    $forged = Request::create('/', 'POST', server: ['HTTP_PADDLE_SIGNATURE' => Server::signature('{}', secret: 'other')], content: '{}');

    expect(Hata::payments()->types())->toContain('paddle');
    $this->assertPaymentProvider(PaddleProvider::class, secrets: ['api_key', 'webhook_secret'], forged: $forged, settings: Server::SETTINGS);
});

it('takes the currencies of Paddle, and refunds a part', function () {
    $provider = new PaddleProvider;

    expect($provider->supports('UAH'))->toBeTrue()->and($provider->supports('USD'))->toBeTrue()->and($provider->supports('RON'))->toBeFalse()
        ->and($provider->refundsPart())->toBeTrue();
});

it('opens a transaction whose price the buyer pays as it is', function () {
    $this->freezeSecond();
    $attempt = paddleAttempt();
    $step = $this->cashier->start($attempt->payment);

    [$request] = Server::sent('create');

    expect(Server::sent('create'))->toHaveCount(1)
        ->and($request->url())->toBe('https://sandbox-api.paddle.com/transactions')
        ->and($request->header('Authorization'))->toBe(['Bearer pdl_sdbx_apikey_hata'])
        ->and($request->header('Paddle-Version'))->toBe(['1'])
        ->and($request->data())->toBe([
            'items' => [['quantity' => 1, 'price' => [
                'description' => 'An e-book',
                'name' => 'An e-book',
                'unit_price' => ['amount' => '10000', 'currency_code' => 'UAH'],
                'tax_mode' => 'internal',
                'quantity' => ['minimum' => 1, 'maximum' => 1],
                'product' => ['name' => 'An e-book', 'tax_category' => 'digital-goods'],
            ]]],
            'custom_data' => ['reference' => $attempt->reference],
        ])
        ->and($attempt->external_id)->toBe(Server::TRANSACTION)
        ->and($attempt->expires_at->equalTo(now()->addDay()))->toBeTrue()
        ->and($step)->toBeInstanceOf(ProviderView::class)->view->toBe('hata::payments.paddle')
        ->viewData->toBe([
            'transaction' => Server::TRANSACTION, 'token' => 'test_client_hata', 'sandbox' => true, 'locale' => 'en',
            'returnUrl' => url('/pay/'.$attempt->payment->token.'/return'),
        ]);
});

it('leaves out a language Paddle has not', function () {
    $step = $this->cashier->start(paddleAttempt(locale: 'uk')->payment);

    expect($step->viewData['locale'])->toBeNull();
});

it('shows Paddle on the payment page, without a key of ours', function (bool $test) {
    $settings = $test ? Server::SETTINGS : [...Server::SETTINGS, 'api_key' => 'pdl_live_apikey_hata', 'client_token' => 'live_client_hata'];
    $gateway = PaymentGateway::factory()->create(['type' => 'paddle', 'settings' => $settings, 'test_mode' => $test]);
    $payment = $this->cashier->create($gateway, 10000, 'UAH', 'An e-book', PaymentMode::Charge, 'en', null);

    $page = $this->post(hata_payment_url($payment))->assertOk()
        ->assertSee('https://cdn.paddle.com/paddle/v2/paddle.js', false)
        ->assertSee(Server::TRANSACTION)
        ->assertSee($settings['client_token'])
        ->assertDontSee($settings['api_key'])
        ->assertDontSee(Server::SECRET);

    expect(str_contains($page->getContent(), "Paddle.Environment.set('sandbox')"))->toBe($test);
})->with([true, false]);

it('calls nothing with keys of the other environment', function (bool $test, array $settings) {
    expect(fn () => paddleAttempt([...Server::SETTINGS, ...$settings], $test))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys');
    Http::assertNothingSent();
})->with([
    'a sandbox key on a live gateway' => [false, ['client_token' => 'live_x']],
    'a sandbox token on a live gateway' => [false, ['api_key' => 'pdl_live_apikey_x']],
    'live keys on a test gateway' => [true, ['api_key' => 'pdl_live_apikey_x', 'client_token' => 'live_x']],
]);

it('is unanswered or refused where no transaction comes back', function (array $answer, string $reason) {
    $this->paddle->answers['create'] = $answer;

    expect(fn () => paddleAttempt())->toThrow(PaymentFailed::class, 'hata::payments.errors.'.$reason);
})->with([
    [[['data' => []], 201], 'unanswered'],
    [[[], 500], 'unanswered'],
    [[['error' => ['code' => 'transaction_default_checkout_url_not_set']], 400], 'refused'],
    [[['error' => []], 403], 'keys'],
]);

it('reads the states', function (string $status, AttemptState $state, PaymentState $payment, int $captured = 0) {
    $attempt = paddleAttempt();
    $after = paddleSays($attempt, $status);

    expect($attempt->refresh())->state->toBe($state)->captured_amount->toBe($captured)
        ->and($after)->state->toBe($payment)->flag->toBeNull()
        ->and(Server::sent('transaction')[0]->url())->toBe('https://sandbox-api.paddle.com/transactions/'.Server::TRANSACTION);
})->with([
    ['paid', AttemptState::Paid, PaymentState::Paid, 10000],
    ['completed', AttemptState::Paid, PaymentState::Paid, 10000],
    ['billed', AttemptState::Pending, PaymentState::Pending],
    ['canceled', AttemptState::Cancelled, PaymentState::Pending],
    ['draft', AttemptState::Pending, PaymentState::Pending],
    ['ready', AttemptState::Pending, PaymentState::Pending],
    ['past_due', AttemptState::Pending, PaymentState::Pending],
]);

it('takes our price as paid, whatever Paddle counts in all', function () {
    $attempt = paddleAttempt();
    $this->paddle->answers['transaction'] = [Server::transaction($attempt, 'completed', grandTotal: 10100)];

    $payment = $this->cashier->refresh($attempt->payment, null);

    expect($payment)->state->toBe(PaymentState::Paid)->flag->toBeNull()
        ->and($attempt->refresh())->captured_amount->toBe(10000)->charged_amount->toBe(10100);
});

it('refunds the whole sum, or a part', function (int $amount, array $body) {
    $attempt = paddleAttempt();
    $payment = paddleSays($attempt, 'completed');

    $this->cashier->refund($payment, $amount, null);

    [$request] = Server::sent('refund');

    expect($request->url())->toBe('https://sandbox-api.paddle.com/adjustments')
        ->and($request->data())->toBe(['action' => 'refund', 'transaction_id' => Server::TRANSACTION, 'reason' => 'An e-book', ...$body]);
})->with([
    'whole' => [10000, ['type' => 'full']],
    'a part' => [3000, ['type' => 'partial', 'tax_mode' => 'internal', 'items' => [['item_id' => Server::ITEM, 'type' => 'partial', 'amount' => '3000']]]],
]);

it('keeps a refund open until Paddle approves it', function () {
    $attempt = paddleAttempt();
    $payment = paddleSays($attempt, 'completed');
    $this->paddle->answers['adjustments'] = [['data' => [Server::adjustment(3000, 'pending_approval')]]];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBe(PaymentOperation::Refund)->refunded_amount->toBe(0)
        ->and(Server::sent('adjustments')[0]->data())->toBe(['transaction_id' => Server::TRANSACTION, 'per_page' => '50']);

    paddleSays($attempt, 'completed', Server::adjustment(3000));

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(3000)->flag->toBeNull();
});

it('records a rejected refund as not done', function () {
    $attempt = paddleAttempt();
    $payment = paddleSays($attempt, 'completed');
    $this->paddle->answers['adjustments'] = [['data' => [Server::adjustment(3000, 'rejected')]]];

    $this->cashier->refund($payment, 3000, null);
    $this->travel(11)->minutes();
    $this->cashier->refresh($payment, null);

    expect($payment->refresh())->operation->toBeNull()->refunded_amount->toBe(0)
        ->and($payment->events()->where('type', 'refund_refused')->count())->toBe(1);
});

it('flags a chargeback nobody asked for', function () {
    $attempt = paddleAttempt();
    paddleSays($attempt, 'completed');

    $payment = paddleSays($attempt, 'completed', Server::adjustment(10000, action: 'chargeback'));

    expect($payment)->refunded_amount->toBe(10000)->flag->toBe(PaymentFlag::Unasked);
});

it('is paid by a signed notice, once', function () {
    $attempt = paddleAttempt();
    $gateway = $attempt->payment->gateway;
    $this->paddle->answers['transaction'] = [Server::transaction($attempt, 'completed')];
    $data = ['id' => Server::TRANSACTION, 'custom_data' => ['reference' => $attempt->reference]];

    $this->paddle->notify($this, $gateway, $data)->assertOk();
    $this->paddle->notify($this, $gateway, $data)->assertOk();

    expect($attempt->payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)
        ->and($attempt->payment->events()->where('type', 'paid')->count())->toBe(1);
});

it('finds the attempt however the notice names it', function (array $data) {
    $attempt = paddleAttempt();
    $this->paddle->answers['transaction'] = [Server::transaction($attempt, 'completed')];

    $this->paddle->notify($this, $attempt->payment->gateway, $data, 'adjustment.updated')->assertOk();

    expect($attempt->payment->refresh()->state)->toBe(PaymentState::Paid);
})->with([
    'an adjustment' => [['id' => 'adj_1', 'transaction_id' => Server::TRANSACTION]],
    'a transaction' => [['id' => Server::TRANSACTION]],
]);

it('refuses a notice that is not proven', function (Closure $signature, array $settings = Server::SETTINGS) {
    $attempt = paddleAttempt();
    $attempt->payment->gateway->update(['settings' => $settings]);
    $data = ['custom_data' => ['reference' => $attempt->reference]];
    $body = json_encode(['event_id' => 'evt_1', 'event_type' => 'transaction.completed', 'data' => $data]);

    $this->paddle->notify($this, $attempt->payment->gateway, $data, signature: $signature($body))->assertForbidden();

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending);
})->with([
    'a wrong secret' => [fn (string $body) => Server::signature($body, secret: 'other')],
    'too old' => [fn (string $body) => Server::signature($body, now()->timestamp - 301)],
    'no secret stored' => [fn (string $body) => Server::signature($body, secret: ''), ['api_key' => 'pdl_sdbx_apikey_hata', 'client_token' => 'test_x']],
]);

it('answers a notice about somebody else\'s transaction, and writes nothing', function () {
    $attempt = paddleAttempt();

    $this->paddle->notify($this, $attempt->payment->gateway, ['id' => 'txn_other'])->assertOk();

    expect($attempt->payment->events()->count())->toBe(2)->and(Server::sent('transaction'))->toBe([]);
});

it('asks to be told again when Paddle does not answer about it', function () {
    $attempt = paddleAttempt();
    $this->paddle->answers['transaction'] = [[], 500];

    $this->paddle->notify($this, $attempt->payment->gateway, ['id' => Server::TRANSACTION])->assertStatus(503);
});

it('cancels the transaction of a cancelled payment', function () {
    $attempt = paddleAttempt();

    $this->cashier->cancel($attempt->payment, null);

    [$request] = Server::sent('cancel');

    expect($request->method())->toBe('PATCH')->and($request->data())->toBe(['status' => 'canceled']);
});

it('checks the key', function () {
    $provider = new PaddleProvider;
    $settings = [...Server::SETTINGS, 'test_mode' => true];
    $provider->check($settings);
    expect(Server::sent('events'))->toHaveCount(1);

    $this->paddle->answers['events'] = [['error' => []], 403];
    expect(fn () => $provider->check($settings))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys')
        ->and(fn () => $provider->check([...$settings, 'test_mode' => false]))->toThrow(PaymentFailed::class, 'hata::payments.errors.keys')
        ->and(Server::sent('events'))->toHaveCount(2);
});

it('does not take a changed checkout for the price paid', function (Closure $change) {
    $attempt = paddleAttempt();
    $transaction = $change(Server::transaction($attempt, 'completed'));
    $this->paddle->answers['transaction'] = [$transaction];

    $payment = $this->cashier->refresh($attempt->payment, null);

    expect($payment)->state->toBe(PaymentState::Pending)->flag->toBe(PaymentFlag::Mismatch)
        ->captured_amount->toBe((int) $transaction['data']['details']['totals']['grand_total']);
})->with([
    'a discount' => [fn (array $transaction) => array_replace_recursive($transaction, ['data' => ['details' => ['totals' => ['discount' => '4000', 'grand_total' => '6000']]]])],
    'another quantity' => [fn (array $transaction) => array_replace_recursive($transaction, ['data' => ['items' => [['quantity' => 2]], 'details' => ['totals' => ['grand_total' => '20000']]]])],
    'another item' => [function (array $transaction) {
        $transaction['data']['items'][] = $transaction['data']['items'][0];

        return $transaction;
    }],
]);

it('counts a refund of all the buyer paid as the whole price', function () {
    $attempt = paddleAttempt();
    $this->paddle->answers['transaction'] = [Server::transaction($attempt, 'completed', grandTotal: 8333)];
    $payment = $this->cashier->refresh($attempt->payment, null);
    $this->paddle->answers['adjustments'] = [['data' => [Server::adjustment(8333)]]];

    $this->cashier->refund($payment, 10000, null);

    expect($payment->refresh())->refunded_amount->toBe(10000)->operation->toBeNull()->flag->toBeNull();
});
