<?php

use App\Models\Booking;
use App\Models\User;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentState;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(RefreshDatabase::class);

beforeEach(function () {
    ScriptedProvider::reset();
    Hata::payments()->add(ScriptedProvider::class);
    $this->gateway = PaymentGateway::factory()->create(['type' => 'scripted']);
});

function startedForCheck(PaymentMode $mode = PaymentMode::Charge): Payment
{
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $payment = app(Cashier::class)->request($booking, test()->gateway, $mode);
    app(Cashier::class)->start($payment);

    return $payment;
}

/**
 * The provider says this of every attempt from now on.
 */
function checkedState(AttemptState $state): void
{
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, $state, $attempt->amount, 'UAH');
}

it('picks up a payment whose notice was lost, two minutes after it began', function () {
    $payment = startedForCheck();
    checkedState(AttemptState::Paid);

    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 0 payment(s).')->assertSuccessful();
    expect($payment->refresh()->state)->toBe(PaymentState::Pending);

    $this->travel(3)->minutes();
    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 1 payment(s).')->assertSuccessful();
    expect($payment->refresh()->state)->toBe(PaymentState::Paid);

    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 0 payment(s).');
});

it('asks often in the first hour, then once an hour, until a day after the attempt ended', function () {
    startedForCheck();
    $asked = function (int $minutes): int {
        $this->travel($minutes)->minutes();
        ScriptedProvider::reset();
        $this->artisan('hata:payments-check');

        return count(ScriptedProvider::given('status'));
    };

    expect($asked(5))->toBe(1)
        ->and($asked(5))->toBe(1)
        ->and($asked(55))->toBe(0)
        ->and($asked(10))->toBe(1)
        ->and($asked(5))->toBe(0)
        ->and($asked(60 * 40))->toBe(1)
        ->and($asked(60 * 10))->toBe(0);
});

it('asks about a cancelled attempt the buyer could still pay, until it ends', function () {
    $payment = startedForCheck();
    app(Cashier::class)->cancel($payment, null);
    ScriptedProvider::reset();

    $this->travel(3)->minutes();
    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 1 payment(s).');
    checkedState(AttemptState::Paid);
    $this->travel(3)->minutes();
    $this->artisan('hata:payments-check');
    expect($payment->refresh())->state->toBe(PaymentState::Paid)->flag->toBe(PaymentFlag::Late);

    app(Cashier::class)->cancel(startedForCheck(), null);
    $this->travel(25)->hours();
    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 0 payment(s).');
});

it('does not ask about a cancelled attempt that was never opened', function () {
    $payment = Payment::factory()->create(['gateway_id' => $this->gateway->id, 'state' => PaymentState::Cancelled]);
    $payment->attempts()->create(['reference' => 'r1', 'amount' => 10000, 'state' => AttemptState::Cancelled]);
    $this->travel(3)->minutes();

    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 0 payment(s).');
});

it('settles an operation nobody answered', function () {
    $payment = startedForCheck(PaymentMode::Hold);
    checkedState(AttemptState::Held);
    app(Cashier::class)->refresh($payment, null);
    ScriptedProvider::$on['capture'] = fn () => throw new RuntimeException;
    expect(fn () => app(Cashier::class)->capture($payment, null, null))->toThrow(PaymentFailed::class);

    checkedState(AttemptState::Paid);
    $this->travel(3)->minutes();
    $this->artisan('hata:payments-check')->assertSuccessful();

    expect($payment->refresh())->state->toBe(PaymentState::Paid)->operation->toBeNull();
});

it('learns that a hold has ended', function () {
    $payment = startedForCheck(PaymentMode::Hold);
    checkedState(AttemptState::Held);
    app(Cashier::class)->refresh($payment, null);
    ScriptedProvider::reset();

    $this->travel(8)->days();
    $this->artisan('hata:payments-check');
    expect(ScriptedProvider::given('status'))->toBe([]);

    checkedState(AttemptState::Released);
    $this->travel(2)->days();
    $this->artisan('hata:payments-check');
    expect($payment->refresh()->state)->toBe(PaymentState::Released);
});

it('goes on when one provider fails, and lets the others have their turn', function () {
    $broken = startedForCheck();
    $good = startedForCheck();
    ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => $attempt->payment_id === $broken->id
        ? throw new RuntimeException
        : new Notice($attempt->reference, null, AttemptState::Paid, 10000, 'UAH');

    $this->travel(3)->minutes();
    $this->artisan('hata:payments-check')->assertSuccessful();

    expect($good->refresh()->state)->toBe(PaymentState::Paid)->and($broken->refresh()->checked_at)->not->toBeNull();
});

it('asks about fifty payments a run, the longest unasked first', function () {
    $payments = Payment::factory()->count(52)->create(['gateway_id' => $this->gateway->id]);
    $payments->each(fn (Payment $payment, int $i) => $payment->attempts()->create(['reference' => 'r'.$i, 'amount' => 10000, 'external_id' => 'e'.$i, 'next_step' => ['step' => 'redirect', 'url' => 'https://pay.test']]));
    $this->travel(3)->minutes();

    $this->artisan('hata:payments-check')->expectsOutputToContain('Checked 50 payment(s).');
    ScriptedProvider::reset();
    $this->travel(1)->minutes();
    $this->artisan('hata:payments-check');

    expect(array_slice(ScriptedProvider::given('status'), 0, 2))->toEqualCanonicalizing(['r50', 'r51']);
});

it('warns once, a day before a hold ends, who may see payments', function () {
    seedRolesAndPermissions();
    $admin = User::factory()->withRole('super-admin')->create(['locale' => 'en']);
    $author = User::factory()->withRole('author')->create();
    $payment = startedForCheck(PaymentMode::Hold);
    checkedState(AttemptState::Held);
    app(Cashier::class)->refresh($payment, null);

    $this->travel(7)->days();
    $this->artisan('hata:payments-check');
    expect($admin->notifications()->count())->toBe(0);

    $this->travel(30)->hours();
    $this->artisan('hata:payments-check');
    $this->artisan('hata:payments-check');

    expect($admin->notifications()->count())->toBe(1)
        ->and($author->notifications()->count())->toBe(0)
        ->and(json_encode($admin->notifications()->sole()->data))->toContain('Booking 7')
        ->and($payment->refresh()->warned_at)->not->toBeNull();
});

it('runs every five minutes, never twice at once', function () {
    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'hata:payments-check'));

    expect($event->expression)->toBe('*/5 * * * *')->and($event->withoutOverlapping)->toBeTrue();
});
