<?php

use App\Models\Booking;
use App\Models\User;
use Hata\Events\PaymentChanged;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentEvent;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptRequest;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Payments\PaymentEventType;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentLine;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use Hata\Payments\ProviderView;
use Hata\Payments\Redirect;
use Hata\Payments\TestProvider;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(RefreshDatabase::class);

beforeEach(function () {
    ScriptedProvider::reset();
    Hata::payments()->add(ScriptedProvider::class)->add(LeanProvider::class);
});

function cashier(): Cashier
{
    return app(Cashier::class);
}

/**
 * A booking of 100.00 with its payment through a gateway of the type.
 *
 * @param  array<string, mixed>  $gateway
 */
function bookingPayment(PaymentMode $mode = PaymentMode::Charge, string $type = 'scripted', array $gateway = []): Payment
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);

    return cashier()->request($booking, PaymentGateway::factory()->create(['type' => $type, ...$gateway]), $mode);
}

/**
 * The payment's newest attempt, after `start()`.
 */
function startedAttempt(Payment $payment): PaymentAttempt
{
    cashier()->start($payment);

    return $payment->attempts()->latest('id')->firstOrFail();
}

/**
 * What the provider says of the attempt: its own amount in hryvnia, unless told otherwise.
 */
function tellOf(PaymentAttempt $attempt, AttemptState $state, mixed ...$more): void
{
    $attempt->refresh();
    cashier()->apply($attempt->payment->gateway, new Notice(...['reference' => $attempt->reference, 'externalId' => null, 'state' => $state, 'amount' => $attempt->amount, 'currency' => 'UAH', ...$more]));
}

/**
 * A payment whose money is taken, or held.
 */
function settledPayment(AttemptState $state = AttemptState::Paid): Payment
{
    $payment = bookingPayment($state === AttemptState::Held ? PaymentMode::Hold : PaymentMode::Charge);
    tellOf(startedAttempt($payment), $state);

    return $payment->refresh();
}

/**
 * @return list<string>
 */
function historyOf(Payment $payment): array
{
    return $payment->events()->orderBy('id')->get()->map(fn (PaymentEvent $event): string => $event->type->value)->all();
}

function refusal(string $reason): string
{
    return "hata::payments.errors.{$reason}";
}

// ---- What is owed

it('makes a payment of a record, in its words, language and sum', function () {
    $payment = bookingPayment(PaymentMode::Hold, gateway: ['test_mode' => true])->refresh();

    expect($payment)
        ->token->toHaveLength(26)
        ->subject_type->toBe(Booking::class)
        ->locale->toBe('uk')
        ->mode->toBe(PaymentMode::Hold)
        ->state->toBe(PaymentState::Pending)
        ->amount->toBe(10000)
        ->currency->toBe('UAH')
        ->description->toBe('Booking 7')
        ->test->toBeTrue()
        ->and($payment->subject->payments->sole()->is($payment))->toBeTrue()
        ->and(historyOf($payment))->toBe(['created'])
        ->and(ScriptedProvider::$calls)->toBe([]);
});

it('gives the pending payment again, at the new sum, and withdraws what was opened at the old one', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $booking = $payment->subject;
    $booking->update(['total' => 15000]);

    $again = cashier()->request($booking, $payment->gateway, PaymentMode::Charge);

    expect($again->is($payment))->toBeTrue()
        ->and($again->amount)->toBe(15000)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Cancelled)
        ->and(ScriptedProvider::given('cancel'))->toBe([$attempt->reference])
        ->and(historyOf($payment))->toBe(['created', 'started', 'amount_changed', 'attempt_cancelled'])
        ->and(startedAttempt($again)->amount)->toBe(15000);
});

it('leaves an open attempt alone when the sum is the same', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);

    cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge);

    expect($attempt->refresh()->state)->toBe(AttemptState::Pending)->and(ScriptedProvider::given('cancel'))->toBe([]);
});

it('makes another payment for another mode or gateway while none of them has money', function () {
    $payment = bookingPayment();
    $booking = $payment->subject;

    $hold = cashier()->request($booking, $payment->gateway, PaymentMode::Hold);
    $other = cashier()->request($booking, PaymentGateway::factory()->create(['type' => 'scripted']), PaymentMode::Charge);
    expect(Payment::query()->count())->toBe(3)->and($hold->is($payment))->toBeFalse()->and($other->is($payment))->toBeFalse();
});

it('gives the payment that has the money again, whatever gateway and mode are asked for', function (AttemptState $state) {
    $payment = settledPayment($state);
    $booking = $payment->subject;
    $payment->gateway->update(['is_active' => false]);

    foreach ([[$payment->gateway, $payment->mode], [PaymentGateway::factory()->create(['type' => 'lean']), PaymentMode::Charge]] as [$gateway, $mode]) {
        $again = cashier()->request($booking, $gateway, $mode);

        expect($again->is($payment))->toBeTrue()
            ->and(fn () => cashier()->start($again))->toThrow(PaymentFailed::class);
    }

    expect(Payment::query()->count())->toBe(1)
        ->and($payment->refresh()->amount)->toBe(10000)
        ->and($booking->coveredAmount())->toBe(10000)
        ->and($booking->paidAmount())->toBe($state === AttemptState::Paid ? 10000 : 0);
})->with([AttemptState::Paid, AttemptState::Held]);

it('asks only for what is not paid or held yet', function (AttemptState $state) {
    $payment = settledPayment($state);
    $booking = $payment->subject;
    $booking->update(['total' => 15000]);

    $rest = cashier()->request($booking, $payment->gateway, $payment->mode);
    expect($rest)->is($payment)->toBeFalse()->amount->toBe(5000);

    $booking->update(['total' => 18000]);
    expect(cashier()->request($booking, $payment->gateway, $payment->mode))->is($rest)->toBeTrue()->amount->toBe(8000);

    tellOf(startedAttempt($rest), $state);
    expect($booking->coveredAmount())->toBe(18000)
        ->and(cashier()->request($booking, $payment->gateway, $payment->mode)->is($rest))->toBeTrue()
        ->and(Payment::query()->count())->toBe(2);
})->with([AttemptState::Paid, AttemptState::Held]);

it('counts money of the wrong sum as given, and asks for the rest', function () {
    $payment = bookingPayment();
    tellOf(startedAttempt($payment), AttemptState::Paid, amount: 9000);

    expect(cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge))->is($payment)->toBeFalse()->amount->toBe(1000);
});

it('asks for nothing more while a person must look at money of another currency, until they cancel the payment', function () {
    $payment = bookingPayment();
    tellOf(startedAttempt($payment), AttemptState::Paid, currency: 'EUR');

    expect(cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge)->is($payment))->toBeTrue();

    cashier()->cancel($payment, null);
    expect(cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge))->is($payment)->toBeFalse()->amount->toBe(10000);
});

it('asks again for what was refunded', function () {
    $payment = settledPayment();
    tellOf($payment->attempts->sole(), AttemptState::Paid, refunded: 10000);

    expect($payment->subject->coveredAmount())->toBe(0)
        ->and(cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge))->is($payment)->toBeFalse()->amount->toBe(10000);
});

it('does not take a test for money in production', function () {
    $payment = bookingPayment(gateway: ['test_mode' => true]);
    tellOf(startedAttempt($payment), AttemptState::Paid);
    $booking = $payment->subject;
    expect(cashier()->request($booking, $payment->gateway, PaymentMode::Charge)->is($payment))->toBeTrue();

    app()->detectEnvironment(fn (): string => 'production');

    expect($booking->coveredAmount())->toBe(0)
        ->and(cashier()->request($booking, $payment->gateway, PaymentMode::Charge))->is($payment)->toBeFalse()->amount->toBe(10000);
});

it('reads the payments as they are now, not as the caller\'s transaction first saw them', function () {
    $booking = bookingPayment()->subject->fresh();
    $gateway = PaymentGateway::query()->firstOrFail();
    $reads = [];
    DB::listen(function ($query) use (&$reads): void {
        if (preg_match('/^select .* from .payment(s|_attempts). where/i', $query->sql) === 1) {
            $reads[] = $query->sql;
        }
    });

    DB::transaction(fn () => cashier()->request($booking, $gateway, PaymentMode::Charge));

    expect($reads)->toHaveCount(3)->each->toContain('for update');
})->skip(fn (): bool => DB::connection()->getDriverName() === 'sqlite', 'SQLite has no row locks.');

it('cancels the pending payment of the old currency', function () {
    $payment = bookingPayment();
    $payment->subject->update(['currency' => 'EUR']);

    $euro = cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge);

    expect($euro->currency)->toBe('EUR')->and($payment->refresh()->state)->toBe(PaymentState::Cancelled);
});

it('makes a payment by hand, with the person who did', function () {
    $user = User::factory()->create();
    $gateway = PaymentGateway::factory()->create(['type' => 'scripted', 'settings' => [PaymentGateway::SEND_LINES => true]]);

    $payment = cashier()->create($gateway, 2500, 'uah', ' Consultation ', PaymentMode::Charge, 'en', $user);
    startedAttempt($payment);

    expect($payment->refresh())->subject->toBeNull()->currency->toBe('UAH')->description->toBe('Consultation')->locale->toBe('en')
        ->and($payment->events()->firstOrFail()->user->is($user))->toBeTrue()
        ->and(ScriptedProvider::given('start')[0])
        ->lines->toEqual([new PaymentLine('Consultation', 1, 2500, 2500)])
        ->email->toBeNull();
});

it('refuses a payment that could not be paid', function (array $change, string $reason) {
    $given = ['amount' => 100, 'currency' => 'UAH', 'description' => 'A', 'mode' => PaymentMode::Charge, 'type' => 'lean', 'is_active' => true, ...$change];
    $gateway = PaymentGateway::factory()->create(['type' => $given['type'], 'is_active' => $given['is_active']]);

    expect(fn () => cashier()->create($gateway, $given['amount'], $given['currency'], $given['description'], $given['mode'], 'en', null))
        ->toThrow(PaymentFailed::class, refusal($reason))
        ->and(Payment::query()->count())->toBe(0);
})->with([
    'nothing' => [['amount' => 0], 'amount'],
    'less than nothing' => [['amount' => -100], 'amount'],
    'a currency it lacks' => [['currency' => 'EUR'], 'currency'],
    'no currency' => [['currency' => 'hryvnia', 'type' => 'test'], 'currency'],
    'no description' => [['description' => ' '], 'description'],
    'a hold it cannot do' => [['mode' => PaymentMode::Hold], 'cannot_hold'],
    'a gateway that is off' => [['is_active' => false], 'gateway_off'],
    'a provider that is gone' => [['type' => 'gone'], 'provider_unknown'],
]);

// ---- Starting

it('opens an attempt at the provider and keeps what it answered', function () {
    $payment = bookingPayment(gateway: ['settings' => [PaymentGateway::SEND_LINES => true]]);

    $step = cashier()->start($payment);

    $attempt = $payment->attempts()->sole();
    $asked = ScriptedProvider::given('start')[0];
    expect($step)->toBeInstanceOf(Redirect::class)->url->toBe('https://pay.test/'.$attempt->reference)
        ->and($asked)->toBeInstanceOf(AttemptRequest::class)
        ->reference->toBe($attempt->reference)
        ->amount->toBe(10000)
        ->currency->toBe('UAH')
        ->mode->toBe(PaymentMode::Charge)
        ->description->toBe('Booking 7')
        ->locale->toBe('uk')
        ->email->toBe('guest@example.com')
        ->returnUrl->toBe(url('/pay/'.$payment->token.'/return'))
        ->notifyUrl->toBe(url('/pay/notify/'.$payment->gateway->key))
        ->and($asked->lines)->toHaveCount(1)
        ->and($attempt)
        ->external_id->toBe('ext-'.$attempt->reference)
        ->state->toBe(AttemptState::Pending)
        ->and($attempt->readData())->toBe(['session' => 's1'])
        ->and(DB::table('payment_attempts')->value('next_step'))->not->toContain('pay.test');
});

it('sends no goods unless the gateway says so', function () {
    startedAttempt(bookingPayment());

    expect(ScriptedProvider::given('start')[0]->lines)->toBe([]);
});

it('gives a live attempt again, and opens another once it has expired', function () {
    $payment = bookingPayment();
    $first = cashier()->start($payment);

    expect(cashier()->start($payment))->toArray()->toBe($first->toArray())
        ->and($payment->attempts()->count())->toBe(1);

    $this->travel(24)->hours();

    expect(cashier()->start($payment)->toArray())->not->toBe($first->toArray())
        ->and($payment->attempts()->count())->toBe(2);
});

it('leaves the payment pending when the provider refuses to open it, and opens another', function () {
    $payment = bookingPayment();
    ScriptedProvider::$on['start'] = fn () => throw new PaymentFailed('No such shop', 'E1');

    expect(fn () => cashier()->start($payment))->toThrow(PaymentFailed::class, 'No such shop')
        ->and($payment->attempts()->sole()->state)->toBe(AttemptState::Failed)
        ->and($payment->events()->where('type', 'failed')->sole()->code)->toBe('E1')
        ->and($payment->refresh()->state)->toBe(PaymentState::Pending);

    ScriptedProvider::$on = [];
    expect(cashier()->start($payment))->toBeInstanceOf(Redirect::class);
});

it('says "no answer" for whatever else a provider throws, and logs none of its words', function () {
    Log::spy();
    ScriptedProvider::$on['start'] = fn () => throw new RuntimeException('token=secret');

    expect(fn () => cashier()->start(bookingPayment()))->toThrow(PaymentFailed::class, refusal('unanswered'));
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'secret') && $context['exception'] === RuntimeException::class);
});

it('takes a notice that comes before the attempt is saved', function () {
    Event::fake([PaymentChanged::class]);
    $payment = bookingPayment();
    ScriptedProvider::$on['start'] = function (AttemptRequest $request) use ($payment) {
        foreach ([1, 2] as $time) {
            cashier()->apply($payment->gateway, new Notice($request->reference, 'ext-1', AttemptState::Paid, 10000, 'UAH', data: ['card' => 'token-1']));
        }

        return new Redirect('https://pay.test', 'ext-1', data: ['session' => 's1', 'card' => null]);
    };

    cashier()->start($payment);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull()
        ->and($payment->attempts()->sole())->state->toBe(AttemptState::Paid)->external_id->toBe('ext-1')
        ->and($payment->attempts()->sole()->readData())->toEqual(['session' => 's1', 'card' => 'token-1'])
        ->and(array_count_values(historyOf($payment))['paid'])->toBe(1);
    Event::assertDispatchedTimes(PaymentChanged::class, 1);
});

it('withdraws an attempt whose payment was cancelled while the provider was opening it', function () {
    $payment = bookingPayment();
    ScriptedProvider::$on['start'] = function (AttemptRequest $request) use ($payment) {
        cashier()->cancel(Payment::query()->findOrFail($payment->id), null);

        return new Redirect('https://pay.test', 'ext-1');
    };

    expect(fn () => cashier()->start($payment))->toThrow(PaymentFailed::class, refusal('changed'))
        ->and(ScriptedProvider::given('cancel'))->toBe([$payment->attempts()->sole()->reference]);
});

it('waits for a start that is running, and does not open a second attempt', function () {
    $payment = bookingPayment();
    $lock = Cache::lock('hata:payments-start:'.$payment->id, 60);
    $lock->get();

    expect(fn () => (new Cashier(Hata::payments(), startWait: 0))->start($payment))->toThrow(PaymentFailed::class, refusal('starting'))
        ->and($payment->attempts()->count())->toBe(0);
});

it('refuses to start', function (Closure $given, string $reason) {
    $payment = bookingPayment(PaymentMode::Hold);
    $given($payment);

    expect(fn () => cashier()->start($payment->refresh()))->toThrow(PaymentFailed::class, refusal($reason))
        ->and(ScriptedProvider::given('start'))->toBe([]);
})->with([
    'a cancelled payment' => [fn (Payment $payment) => cashier()->cancel($payment, null), 'closed'],
    'a gateway that is off' => [fn (Payment $payment) => $payment->gateway->update(['is_active' => false]), 'gateway_off'],
    'a provider that is gone' => [fn (Payment $payment) => Hata::payments()->remove('scripted'), 'provider_unknown'],
    'a record in the trash' => [fn (Payment $payment) => $payment->subject->delete(), 'record_gone'],
    'a record that is gone' => [fn (Payment $payment) => $payment->subject->forceDelete(), 'record_gone'],
    'keys that cannot be read' => [fn (Payment $payment) => DB::table('payment_gateways')->update(['settings' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('{}')]), 'settings_unreadable'],
]);

it('refuses to start what is paid or held', function (AttemptState $state) {
    expect(fn () => cashier()->start(settledPayment($state)))->toThrow(PaymentFailed::class, refusal('closed'));
})->with([AttemptState::Paid, AttemptState::Held]);

it('refuses to call a provider inside a transaction', function () {
    $payment = bookingPayment();

    expect(fn () => DB::transaction(fn () => cashier()->start($payment)))->toThrow(LogicException::class, 'transaction');
});

it('starts nothing while the feature is off, and does all the rest', function () {
    $payment = settledPayment(AttemptState::Held);
    $open = bookingPayment();
    $attempt = startedAttempt($open);
    Hata::features()->switch(['payments' => false]);

    expect(fn () => cashier()->start($open))->toThrow(PaymentFailed::class, refusal('off'));

    tellOf($attempt, AttemptState::Paid);
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH', refunded: $attempt->state === AttemptState::Paid ? 10000 : 0);
    cashier()->capture($payment, null, null);
    cashier()->refund($payment, 10000, null);

    expect($open->refresh()->state)->toBe(PaymentState::Paid)
        ->and($payment->refresh())->state->toBe(PaymentState::Paid)->refunded_amount->toBe(10000);
});

// ---- What the provider says

it('is paid once by a success, however often it is told', function () {
    Event::fake([PaymentChanged::class]);
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $this->freezeSecond();

    tellOf($attempt, AttemptState::Paid, charged: 12000, code: 'ok');
    tellOf($attempt, AttemptState::Paid, charged: 12000, code: 'ok');

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull()->paid_at->eq(now())->toBeTrue()
        ->and($attempt->refresh()->charged_amount)->toBe(12000)
        ->and($payment->subject->paidAmount())->toBe(10000)
        ->and(historyOf($payment))->toBe(['created', 'started', 'paid']);
    Event::assertDispatchedTimes(PaymentChanged::class, 1);
    Event::assertDispatched(fn (PaymentChanged $event): bool => $event->from === PaymentState::Pending && $event->payment->state === PaymentState::Paid);
});

it('tells of a change only after it is committed, and a listener that throws costs nothing', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $level = null;
    Event::listen(function (PaymentChanged $event) use (&$level): void {
        $level = DB::transactionLevel();
        throw new RuntimeException('listener');
    });
    $outside = DB::transactionLevel();

    tellOf($attempt, AttemptState::Paid);

    expect($level)->toBe($outside)->and($payment->refresh()->state)->toBe(PaymentState::Paid);
});

it('finds the attempt by the provider\'s id, of its own gateway only', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $notice = new Notice(null, $attempt->external_id, AttemptState::Paid, 10000, 'UAH');

    expect(fn () => cashier()->apply(PaymentGateway::factory()->create(['type' => 'scripted']), $notice))->toThrow(PaymentFailed::class, refusal('unknown_attempt'))
        ->and(fn () => cashier()->apply($payment->gateway, new Notice('other', $attempt->external_id, AttemptState::Paid, 10000, 'UAH')))->toThrow(PaymentFailed::class, refusal('unknown_attempt'))
        ->and(fn () => cashier()->apply($payment->gateway, new Notice(null, null, AttemptState::Paid)))->toThrow(PaymentFailed::class, refusal('unknown_attempt'))
        ->and($payment->refresh()->state)->toBe(PaymentState::Pending);

    cashier()->apply($payment->gateway, $notice);

    expect($payment->refresh()->state)->toBe(PaymentState::Paid);
});

it('stays pending when an attempt fails, and opens another', function (AttemptState $state) {
    Event::fake([PaymentChanged::class]);
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);

    tellOf($attempt, $state, code: 'declined');

    expect($payment->refresh()->state)->toBe(PaymentState::Pending)
        ->and($attempt->refresh()->state)->toBe($state)
        ->and($payment->events()->latest('id')->first()->code)->toBe('declined')
        ->and(startedAttempt($payment)->is($attempt))->toBeFalse();
    Event::assertNotDispatched(PaymentChanged::class);
})->with([AttemptState::Failed, AttemptState::Expired]);

it('believes money after a failure', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);

    tellOf($attempt, AttemptState::Failed, at: now());
    tellOf($attempt, AttemptState::Paid, at: now()->subMinute());

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->flag->toBeNull();
});

it('does not go back, whatever comes later', function (AttemptState $late) {
    $payment = settledPayment();

    tellOf($payment->attempts->sole(), $late);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)
        ->and($payment->attempts()->sole()->state)->toBe(AttemptState::Paid)
        ->and(historyOf($payment))->toBe(['created', 'started', 'paid']);
})->with([AttemptState::Pending, AttemptState::Held, AttemptState::Failed, AttemptState::Released]);

it('leaves out what is older than what it knows', function () {
    $payment = settledPayment();
    $attempt = $payment->attempts->sole();
    tellOf($attempt, AttemptState::Paid, refunded: 3000, at: now('Europe/Kyiv'));

    tellOf($attempt, AttemptState::Paid, refunded: 5000, at: now()->subMinutes(5));

    expect($payment->refresh()->refunded_amount)->toBe(3000)
        ->and($attempt->refresh()->provider_updated_at->diffInSeconds(now()))->toBeLessThan(5);
});

it('records money that came after the payment was cancelled, and flags it', function () {
    Event::fake([PaymentChanged::class]);
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    cashier()->cancel($payment, null);

    tellOf($attempt, AttemptState::Paid);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->flag->toBe(PaymentFlag::Late)->captured_amount->toBe(10000)
        ->and($payment->events()->latest('id')->first())->type->toBe(PaymentEventType::Flagged)->code->toBe('late');
    Event::assertDispatched(fn (PaymentChanged $event): bool => $event->from === PaymentState::Cancelled);
});

it('does not mark paid what is not the sum of the attempt', function (array $told, int $captured) {
    $payment = bookingPayment();

    tellOf(startedAttempt($payment), AttemptState::Paid, ...$told);

    expect($payment->refresh())->state->toBe(PaymentState::Pending)->flag->toBe(PaymentFlag::Mismatch)->captured_amount->toBe($captured)
        ->and(fn () => cashier()->start($payment))->toThrow(PaymentFailed::class, refusal('closed'));
})->with([
    'less' => [['amount' => 9000], 9000],
    'more' => [['amount' => 11000], 11000],
    'less taken than asked' => [['captured' => 100], 100],
    'another currency' => [['currency' => 'EUR'], 0],
    'no amount' => [['amount' => null], 10000],
    'no currency' => [['currency' => null], 10000],
]);

it('records the old sum when what is owed changed while the buyer was paying', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $payment->subject->update(['total' => 15000]);
    cashier()->request($payment->subject, $payment->gateway, PaymentMode::Charge);

    tellOf($attempt, AttemptState::Paid);

    expect($payment->refresh())->state->toBe(PaymentState::Pending)->flag->toBe(PaymentFlag::Mismatch)->captured_amount->toBe(10000)->amount->toBe(15000)
        ->and($payment->subject->paidAmount())->toBe(10000)
        ->and($payment->refundable())->toBe(10000);
});

it('flags a second success, and its refund settles it', function () {
    $payment = bookingPayment();
    $first = startedAttempt($payment);
    $this->travel(2)->days();
    $second = startedAttempt($payment);

    tellOf($first, AttemptState::Paid);
    tellOf($second, AttemptState::Paid);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->flag->toBe(PaymentFlag::Twice)->captured_amount->toBe(20000)
        ->and($payment->refundable())->toBe(10000)
        ->and(fn () => cashier()->refund($payment, 20000, null))->toThrow(PaymentFailed::class, refusal('refund_too_much'));

    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH', refunded: 10000);
    cashier()->refund($payment, 10000, null);

    expect(ScriptedProvider::given('refund'))->toBe([[$second->reference, 10000]])
        ->and($payment->refresh())->flag->toBeNull()->state->toBe(PaymentState::Paid)->refunded_amount->toBe(10000)
        ->and(historyOf($payment))->toContain('flagged');
});

it('counts no test payment as money in production', function () {
    $payment = bookingPayment(gateway: ['test_mode' => true]);
    tellOf(startedAttempt($payment), AttemptState::Paid);

    expect($payment->subject->paidAmount())->toBe(10000);

    app()->detectEnvironment(fn (): string => 'production');

    expect($payment->subject->paidAmount())->toBe(0);
});

it('keeps an attempt a test when its gateway leaves the test mode', function () {
    $payment = bookingPayment(gateway: ['test_mode' => true]);
    $test = startedAttempt($payment);
    $payment->gateway->update(['test_mode' => false]);

    $live = startedAttempt($payment->refresh());
    expect($live)->is($test)->toBeFalse()->test->toBeFalse()
        ->and($payment->refresh()->test)->toBeFalse()
        ->and($test->refresh()->state)->toBe(AttemptState::Cancelled);

    tellOf($test, AttemptState::Paid);
    expect($payment->refresh()->test)->toBeTrue();
});

it('records the money of an attempt whose own data cannot be read any more', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    DB::table('payment_attempts')->update(['data' => 'broken', 'next_step' => 'broken']);

    tellOf($attempt, AttemptState::Paid, data: ['id' => 5]);

    expect($payment->refresh()->state)->toBe(PaymentState::Paid)->and($attempt->refresh()->readData())->toBe(['id' => 5]);
});

// ---- Holds

it('holds the money, and takes less than is held', function () {
    $user = User::factory()->create();
    $payment = bookingPayment(PaymentMode::Hold, 'test');
    $this->freezeSecond();
    $step = cashier()->start($payment);
    cashier()->apply($payment->gateway, app(TestProvider::class)->pay($payment->attempts()->sole()->reference));

    expect($step)->toBeInstanceOf(ProviderView::class)
        ->and($payment->refresh())->state->toBe(PaymentState::Held)->captured_amount->toBe(0)->held_until->eq(now()->addDays(7))->toBeTrue()
        ->and($payment->subject->paidAmount())->toBe(0);

    $captured = cashier()->capture($payment, 6000, $user);

    expect($captured)->state->toBe(PaymentState::Paid)->captured_amount->toBe(6000)->flag->toBeNull()->operation->toBeNull()->held_until->toBeNull()
        ->and($payment->events()->where('type', 'capture_asked')->sole())->amount->toBe(6000)->user_id->toBe($user->id)
        ->and(historyOf($payment))->toBe(['created', 'started', 'held', 'capture_asked', 'paid']);
});

it('releases a hold', function () {
    $payment = bookingPayment(PaymentMode::Hold, 'test');
    cashier()->start($payment);
    cashier()->apply($payment->gateway, app(TestProvider::class)->pay($payment->attempts()->sole()->reference));

    expect(cashier()->release($payment, null))->state->toBe(PaymentState::Released)->operation->toBeNull()
        ->and(fn () => cashier()->start($payment))->toThrow(PaymentFailed::class, refusal('closed'))
        ->and(fn () => cashier()->capture($payment, null, null))->toThrow(PaymentFailed::class, refusal('not_held'));
});

it('releases a hold of the wrong sum, and the payment can be paid again', function () {
    $payment = bookingPayment(PaymentMode::Hold);
    tellOf(startedAttempt($payment), AttemptState::Held, amount: 9000);
    expect($payment->refresh())->state->toBe(PaymentState::Pending)->flag->toBe(PaymentFlag::Mismatch)
        ->and(fn () => cashier()->capture($payment, null, null))->toThrow(PaymentFailed::class, refusal('not_held'));

    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Released);

    expect(cashier()->release($payment, null))->state->toBe(PaymentState::Pending)->flag->toBeNull()
        ->and(cashier()->start($payment))->toBeInstanceOf(Redirect::class);
});

it('releases the second of two holds and keeps the first', function () {
    $payment = bookingPayment(PaymentMode::Hold);
    $first = startedAttempt($payment);
    $this->travel(2)->days();
    $second = startedAttempt($payment);
    tellOf($first, AttemptState::Held);
    tellOf($second, AttemptState::Held);
    expect($payment->refresh())->state->toBe(PaymentState::Held)->flag->toBe(PaymentFlag::Twice);

    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Released);

    expect(cashier()->release($payment, null))->state->toBe(PaymentState::Held)->flag->toBeNull()
        ->and(ScriptedProvider::given('release'))->toBe([$second->reference]);
});

it('takes the hold\'s own sum when a capture is told without one', function () {
    $payment = settledPayment(AttemptState::Held);

    tellOf($payment->attempts->sole(), AttemptState::Paid, amount: null, currency: null);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->captured_amount->toBe(10000)->flag->toBeNull();
});

it('refuses a capture that cannot be', function (?int $amount, string $reason) {
    $payment = settledPayment(AttemptState::Held);

    expect(fn () => cashier()->capture($payment, $amount, null))->toThrow(PaymentFailed::class, refusal($reason))
        ->and($payment->refresh()->operation)->toBeNull()
        ->and(ScriptedProvider::given('capture'))->toBe([]);
})->with([[0, 'amount'], [10001, 'capture_too_much'], [5000, 'cannot_capture_part']]);

it('gives the goods at a capture, and one line where they do not add up', function () {
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH');
    $lines = [];

    foreach ([10000, 8000] as $total) {
        $payment = settledPayment(AttemptState::Held);
        $payment->gateway->mergeSettings([PaymentGateway::SEND_LINES => true])->save();
        $payment->subject->update(['total' => $total]);
        cashier()->capture($payment, null, null);
        $lines[] = ScriptedProvider::given('capture')[count($lines)][1][0]->sku;
    }

    expect($lines)->toBe(['B-'.Booking::query()->min('id'), null]);
});

it('says that a gateway cannot do what its provider cannot', function () {
    $payment = bookingPayment(type: 'lean');
    tellOf(startedAttempt($payment), AttemptState::Paid);

    expect(fn () => cashier()->capture($payment, null, null))->toThrow(PaymentFailed::class, refusal('cannot_hold'))
        ->and(fn () => cashier()->release($payment, null))->toThrow(PaymentFailed::class, refusal('cannot_hold'))
        ->and(fn () => cashier()->refund($payment, 100, null))->toThrow(PaymentFailed::class, refusal('cannot_refund'));
});

// ---- Refunds, and a provider that does not answer

it('refunds a part, and never more than was taken', function () {
    $payment = bookingPayment(type: 'test');
    cashier()->start($payment);
    cashier()->apply($payment->gateway, app(TestProvider::class)->pay($payment->attempts()->sole()->reference));
    Event::fake([PaymentChanged::class]);

    expect(cashier()->refund($payment, 4000, null))->state->toBe(PaymentState::Paid)->refunded_amount->toBe(4000)->operation->toBeNull()
        ->and($payment->subject->paidAmount())->toBe(6000)
        ->and(fn () => cashier()->refund($payment, 6001, null))->toThrow(PaymentFailed::class, refusal('refund_too_much'))
        ->and(fn () => cashier()->refund($payment, 0, null))->toThrow(PaymentFailed::class, refusal('amount'));
    Event::assertDispatchedTimes(PaymentChanged::class, 1);

    expect(cashier()->refund($payment, 6000, null)->refunded_amount)->toBe(10000);
});

it('refuses a part of a refund where the provider gives back only the whole', function () {
    expect(fn () => cashier()->refund(settledPayment(), 100, null))->toThrow(PaymentFailed::class, refusal('cannot_refund_part'));
});

it('does not refund twice while the provider has not answered', function () {
    $payment = settledPayment();
    ScriptedProvider::$on['refund'] = fn () => throw new RuntimeException('timeout');

    expect(fn () => cashier()->refund($payment, 10000, null))->toThrow(fn (PaymentFailed $failure) => expect($failure->unanswered)->toBeTrue())
        ->and($payment->refresh())->operation->toBe(PaymentOperation::Refund)->operation_amount->toBe(10000)
        ->and(fn () => cashier()->refund($payment, 10000, null))->toThrow(PaymentFailed::class, refusal('busy'));

    // the provider does not know of it: too early to believe
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH', refunded: 0);
    cashier()->refresh($payment, null);

    expect(fn () => cashier()->refund($payment, 10000, null))->toThrow(PaymentFailed::class, refusal('busy'))
        ->and(ScriptedProvider::given('refund'))->toHaveCount(1);
});

it('settles an unanswered refund by a notice', function () {
    $payment = settledPayment();
    ScriptedProvider::$on['refund'] = fn () => throw new RuntimeException('timeout');
    rescue(fn () => cashier()->refund($payment, 10000, null), report: false);

    tellOf($payment->attempts()->sole(), AttemptState::Paid, refunded: 10000);

    expect($payment->refresh())->operation->toBeNull()->operation_amount->toBeNull()->refunded_amount->toBe(10000);
});

it('settles an unanswered refund that was never done, once the provider has had its time', function () {
    $payment = settledPayment();
    ScriptedProvider::$on['refund'] = fn () => throw new RuntimeException('timeout');
    rescue(fn () => cashier()->refund($payment, 10000, null), report: false);
    $busy = true;
    ScriptedProvider::$on['status'] = function (PaymentAttempt $attempt) use (&$busy) {
        return new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH', refunded: 0, busy: $busy);
    };
    $this->travel(11)->minutes();

    expect(cashier()->refresh($payment, null)->operation)->toBe(PaymentOperation::Refund);

    $busy = false;

    expect(cashier()->refresh($payment, null))->operation->toBeNull()->refunded_amount->toBe(0)
        ->and(historyOf($payment))->toContain('refund_refused');
});

it('lets go of a refund the provider refused', function () {
    $payment = settledPayment();
    ScriptedProvider::$on['refund'] = fn () => throw new PaymentFailed('Not enough money', '51');

    expect(fn () => cashier()->refund($payment, 10000, null))->toThrow(PaymentFailed::class, 'Not enough money')
        ->and($payment->refresh()->operation)->toBeNull()
        ->and($payment->events()->latest('id')->first())->type->toBe(PaymentEventType::RefundRefused)->code->toBe('51')->amount->toBe(10000);
});

it('keeps an operation open when the provider took it and says nothing yet', function () {
    $payment = settledPayment(AttemptState::Held);
    ScriptedProvider::$on['status'] = fn () => throw new RuntimeException('down');

    expect(cashier()->capture($payment, null, null))->state->toBe(PaymentState::Held)->operation->toBe(PaymentOperation::Capture)
        ->and(fn () => cashier()->release($payment, null))->toThrow(PaymentFailed::class, refusal('busy'));

    tellOf($payment->attempts()->sole(), AttemptState::Paid);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->operation->toBeNull();
});

it('learns of a refund made in the provider\'s cabinet', function () {
    $payment = settledPayment();

    tellOf($payment->attempts->sole(), AttemptState::Paid, refunded: 2500);

    expect($payment->refresh()->refunded_amount)->toBe(2500)
        ->and($payment->events()->where('type', PaymentEventType::Refunded)->sole()->amount)->toBe(2500);
});

it('flags a refund nobody asked for, as a chargeback is', function () {
    Event::fake([PaymentChanged::class]);
    $payment = settledPayment();
    tellOf($payment->attempts->sole(), AttemptState::Paid, refunded: 10000);
    tellOf($payment->attempts->sole(), AttemptState::Paid, refunded: 10000);

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->flag->toBe(PaymentFlag::Unasked)
        ->and(array_slice(historyOf($payment), -2))->toBe(['refunded', 'flagged'])
        ->and($payment->flag->label())->not->toContain('hata::')
        ->and(__('hata::payments.flag_help.unasked'))->not->toContain('hata::');
    Event::assertDispatchedTimes(PaymentChanged::class, 2);
});

it('flags what was refunded beyond what was asked for', function (int $refunded, ?string $flag) {
    $payment = bookingPayment(type: 'test');
    tellOf(startedAttempt($payment), AttemptState::Paid);
    $payment->refresh()->fill(['operation' => PaymentOperation::Refund, 'operation_amount' => 4000, 'operation_attempt_id' => $payment->attempts()->sole()->id, 'operation_at' => now()])->save();

    tellOf($payment->attempts()->sole(), AttemptState::Paid, refunded: $refunded);

    expect($payment->refresh()->operation)->toBeNull()->and($payment->flag?->value)->toBe($flag);
})->with([[4000, null], [10000, 'unasked']]);

it('does not flag the refund of money that was already in question', function () {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    tellOf($attempt, AttemptState::Paid, amount: 9000);

    tellOf($attempt, AttemptState::Paid, amount: 9000, refunded: 9000);

    expect($payment->refresh())->flag->toBeNull()->state->toBe(PaymentState::Pending);
});

// ---- Asking, returning, cancelling

it('asks the provider, and writes who asked', function () {
    $user = User::factory()->create();
    $payment = bookingPayment(type: 'lean');
    startedAttempt($payment);

    expect(cashier()->refresh($payment, $user)->state)->toBe(PaymentState::Paid)
        ->and($payment->events()->where('type', 'checked')->sole()->user_id)->toBe($user->id);
});

it('asks about every attempt with money, however many came after it', function () {
    $payment = bookingPayment();
    $first = startedAttempt($payment);
    tellOf($first, AttemptState::Paid);

    foreach (range(1, 7) as $i) {
        $payment->attempts()->create(['reference' => 'later-'.$i, 'amount' => 10000, 'external_id' => 'e'.$i, 'state' => AttemptState::Cancelled]);
    }

    ScriptedProvider::$on['refund'] = fn () => throw new RuntimeException('timeout');
    rescue(fn () => cashier()->refund($payment, 10000, null), report: false);
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => $attempt->is($first)
        ? new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH', refunded: 10000)
        : new Notice($attempt->reference, null, AttemptState::Cancelled);

    expect(cashier()->refresh($payment, null))->operation->toBeNull()->refunded_amount->toBe(10000)
        ->and(ScriptedProvider::given('status'))->toBe(['later-7', 'later-6', 'later-5', 'later-4', 'later-3', $first->reference]);
});

it('says that the provider did not answer when asked', function () {
    $payment = bookingPayment();
    startedAttempt($payment);
    ScriptedProvider::$on['status'] = fn () => throw new RuntimeException('down');

    expect(fn () => cashier()->refresh($payment, null))->toThrow(PaymentFailed::class, refusal('unanswered'));
});

it('completes what the buyer approved, once', function () {
    $payment = bookingPayment();
    startedAttempt($payment);
    $request = Request::create('/return', 'GET', ['approved' => '1']);
    $inside = null;
    ScriptedProvider::$on['complete'] = function (PaymentAttempt $attempt) use ($payment, $request, &$inside) {
        $inside ??= cashier()->complete(Payment::query()->findOrFail($payment->id), $request)->state;

        return new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH');
    };

    expect(cashier()->complete($payment, $request)->state)->toBe(PaymentState::Paid)
        ->and($inside)->toBe(PaymentState::Pending)
        ->and(cashier()->complete($payment, $request)->state)->toBe(PaymentState::Paid)
        ->and(ScriptedProvider::given('complete'))->toBe(['1']);
});

it('completes again when the buyer had not approved', function () {
    $payment = bookingPayment();
    startedAttempt($payment);
    ScriptedProvider::$on['complete'] = fn () => throw new PaymentFailed('Not approved');

    expect(fn () => cashier()->complete($payment, new Request))->toThrow(PaymentFailed::class, 'Not approved');

    ScriptedProvider::$on = [];

    expect(cashier()->complete($payment, new Request)->state)->toBe(PaymentState::Paid);
});

it('takes no money on the return for what may not be paid any more, and only asks', function (Closure $given) {
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);
    $given($payment);

    expect(cashier()->complete($payment->refresh(), new Request)->state)->toBe(PaymentState::Pending)
        ->and(ScriptedProvider::given('complete'))->toBe([])
        ->and(ScriptedProvider::given('status'))->toBe([$attempt->reference])
        ->and($attempt->refresh()->returned_at)->toBeNull();
})->with([
    'a record in the trash' => [fn (Payment $payment) => $payment->subject->delete()],
    'online payment is off' => [fn () => Hata::features()->switch(['payments' => false])],
    'another sum is owed' => [fn (Payment $payment) => $payment->update(['amount' => 15000])],
    'a person must look at it' => [fn (Payment $payment) => $payment->update(['flag' => PaymentFlag::Mismatch])],
]);

it('completes a payment made by hand, which has no record', function () {
    $payment = cashier()->create(PaymentGateway::factory()->create(['type' => 'scripted']), 2500, 'UAH', 'Consultation', PaymentMode::Charge, 'en', null);
    startedAttempt($payment);

    expect(cashier()->complete($payment, new Request)->state)->toBe(PaymentState::Paid);
});

it('only asks where the money needs no completing', function () {
    $payment = bookingPayment(type: 'lean');
    startedAttempt($payment);

    expect(cashier()->complete($payment, new Request)->state)->toBe(PaymentState::Paid);
});

it('cancels a pending payment with its open attempts', function () {
    Event::fake([PaymentChanged::class]);
    $user = User::factory()->create();
    $payment = bookingPayment();
    $attempt = startedAttempt($payment);

    cashier()->cancel($payment, $user);
    cashier()->cancel($payment, $user);

    expect($payment->refresh()->state)->toBe(PaymentState::Cancelled)
        ->and($attempt->refresh()->state)->toBe(AttemptState::Cancelled)
        ->and(ScriptedProvider::given('cancel'))->toBe([$attempt->reference])
        ->and($payment->events()->where('type', 'cancelled')->sole()->user_id)->toBe($user->id);
    Event::assertDispatchedTimes(PaymentChanged::class, 1);
});

it('asks at once what happened when the provider will not withdraw an attempt', function () {
    $payment = bookingPayment();
    startedAttempt($payment);
    ScriptedProvider::$on['cancel'] = fn () => throw new PaymentFailed('Already paid');
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH');

    expect(cashier()->cancel($payment, null))->state->toBe(PaymentState::Paid)->flag->toBe(PaymentFlag::Late);
});

it('does not cancel a payment with money', function (AttemptState $state) {
    expect(fn () => cashier()->cancel(settledPayment($state), null))->toThrow(PaymentFailed::class, refusal('not_pending'));
})->with([AttemptState::Paid, AttemptState::Held]);

it('withdraws at the provider only after the caller\'s own transaction', function () {
    $payment = bookingPayment();
    startedAttempt($payment);

    DB::transaction(function () use ($payment): void {
        cashier()->cancel($payment, null);
        expect(ScriptedProvider::given('cancel'))->toBe([]);
    });

    expect(ScriptedProvider::given('cancel'))->toHaveCount(1);
});

it('keeps the payments of a record that is deleted', function () {
    $payment = settledPayment();
    $payment->subject->forceDelete();

    expect($payment->refresh())->description->toBe('Booking 7')->subject->toBeNull();
});
