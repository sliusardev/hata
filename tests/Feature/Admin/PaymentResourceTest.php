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
use Hata\Payments\PaymentEventType;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentFlag;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentsCheck;
use Hata\Payments\PaymentState;
use Hata\Payments\TestProvider;
use Hata\Testing\AssertsListQueries;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ScriptedProvider::reset();
    Hata::payments()->add(ScriptedProvider::class)->add(LeanProvider::class);
});

/**
 * @param  list<string>  $abilities  of `payments`
 */
function cashDesk(array $abilities = ['view', 'manage']): User
{
    $user = User::factory()->withPermissions(['admin.access', ...array_map(fn (string $ability): string => "payments.{$ability}", $abilities)])->create();
    test()->actingAs($user);

    return $user;
}

function paymentsList(): Testable
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'payments']);
}

function paymentCard(Payment $payment): Testable
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'payments', 'record' => $payment->id]);
}

/**
 * A payment of the test service that the buyer has paid, or that is held.
 */
function paidByTest(PaymentMode $mode = PaymentMode::Charge, int $amount = 10000): Payment
{
    $gateway = PaymentGateway::factory()->create(['name' => 'Card', 'type' => 'test']);
    $cashier = app(Cashier::class);
    $payment = $cashier->create($gateway, $amount, 'UAH', 'Order 1024', $mode, 'uk', null);
    $cashier->start($payment);
    $cashier->apply($gateway, app(TestProvider::class)->pay($payment->attempts()->sole()->reference));

    return $payment->refresh();
}

function moneyOf(string $html): string
{
    return (string) preg_replace('/\s/u', ' ', $html);
}

describe('the list', function () {
    it('needs payments.view, and lets nobody add, change or delete one', function () {
        $payment = Payment::factory()->create();
        $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/payments')->assertForbidden();
        $this->get("/admin/payments/{$payment->id}/edit")->assertForbidden();
        $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/payments')->assertOk()->assertSee('Consultation');

        $this->actingAs(User::factory()->withRole('super-admin')->create());
        $this->get('/admin/payments/create')->assertNotFound();
        paymentsList()->mountAction('delete', record: $payment)->assertForbidden();
        paymentCard($payment)->call('save')->assertForbidden();
        expect($payment->fresh())->not->toBeNull();
    });

    it('shows what, how much, through which gateway and where it stands', function () {
        cashDesk(['view']);
        Payment::factory()->create(['description' => 'Order 77', 'amount' => 123450, 'state' => PaymentState::Held, 'test' => true, 'flag' => PaymentFlag::Twice, 'gateway_id' => PaymentGateway::factory()->create(['name' => 'Main shop'])]);

        $page = paymentsList()->assertSee(['Order 77', 'Main shop', __('hata::payments.states.held'), __('hata::payments.test_mark'), __('hata::payments.flags.twice')]);
        expect(moneyOf($page->html()))->toContain('1,234.50');
    });

    it('has tabs by state, and one of the payments a person must look at', function () {
        cashDesk(['view']);

        foreach (['One pending' => PaymentState::Pending, 'One held' => PaymentState::Held, 'One paid' => PaymentState::Paid, 'One released' => PaymentState::Released, 'One cancelled' => PaymentState::Cancelled] as $description => $state) {
            Payment::factory()->create(['description' => $description, 'state' => $state, 'flag' => $state === PaymentState::Cancelled ? PaymentFlag::Late : null]);
        }

        $shown = fn (string $tab): array => collect(paymentsList()->set('activeTab', $tab)->instance()->records->items())->pluck('description')->sort()->values()->all();

        expect($shown('all'))->toHaveCount(5)
            ->and($shown('attention'))->toBe(['One cancelled'])
            ->and($shown('pending'))->toBe(['One pending'])
            ->and($shown('held'))->toBe(['One held'])
            ->and($shown('paid'))->toBe(['One paid'])
            ->and($shown('closed'))->toBe(['One cancelled', 'One released']);
    });

    it('costs a fixed number of queries', function () {
        cashDesk();
        $this->assertListQueriesStable(fn (int $count) => Payment::factory()->count($count)->create(), fn () => $this->get('/admin/payments')->assertOk());
    });
});

describe('"Create payment"', function () {
    beforeEach(fn () => $this->gateway = PaymentGateway::factory()->create(['name' => 'Card', 'type' => 'scripted']));

    it('makes a payment, opens its card with the link, and the link opens the page', function () {
        $user = cashDesk();
        paymentsList()->callAction('create', ['gateway' => (string) $this->gateway->id, 'amount' => '1234.5', 'currency' => 'EUR', 'description' => 'Deposit', 'mode' => 'hold'], placement: 'header')
            ->assertHasNoActionErrors()->assertRedirect('/admin/payments/'.Payment::query()->sole()->id.'/edit');

        $payment = Payment::query()->sole();
        expect($payment->only(['amount', 'currency', 'description', 'mode', 'subject_type']))->toBe(['amount' => 123450, 'currency' => 'EUR', 'description' => 'Deposit', 'mode' => PaymentMode::Hold, 'subject_type' => null])
            ->and($payment->events()->sole()->user_id)->toBe($user->id);
        paymentCard($payment)->assertSeeHtml(hata_payment_url($payment));
        $this->get(hata_payment_url($payment))->assertOk()->assertSee('Deposit');
    });

    it('needs payments.manage, also when forged', function () {
        cashDesk(['view']);
        paymentsList()->assertDontSee(__('hata::payments.create.action'))->mountAction('create', placement: 'header')->assertForbidden();
        expect(Payment::query()->count())->toBe(0);
    });

    it('refuses a sum of nothing, one finer than the currency, and a currency the gateway lacks', function (array $data, string $field) {
        cashDesk();
        // another gateway takes any currency, so the list offers them all
        PaymentGateway::factory()->create(['type' => 'test']);
        paymentsList()->callAction('create', ['gateway' => (string) $this->gateway->id, 'amount' => '10', 'currency' => 'UAH', 'description' => 'Deposit', ...$data], placement: 'header')
            ->assertHasActionErrors([$field]);
        expect(Payment::query()->count())->toBe(0);
    })->with([
        [['amount' => '0'], 'amount'],
        [['amount' => '-5'], 'amount'],
        [['amount' => '10.555'], 'amount'],
        [['amount' => ''], 'amount'],
        [['currency' => 'USD'], 'currency'],
        [['currency' => 'XXX'], 'currency'],
        [['description' => ''], 'description'],
        [['description' => str_repeat('x', 256)], 'description'],
        [['gateway' => '999'], 'gateway'],
    ]);

    it('charges at once where the gateway cannot hold', function () {
        cashDesk();
        $lean = PaymentGateway::factory()->create(['type' => 'lean']);
        paymentsList()->callAction('create', ['gateway' => (string) $lean->id, 'amount' => '10', 'currency' => 'UAH', 'description' => 'Deposit', 'mode' => 'hold'], placement: 'header')->assertHasNoActionErrors();
        expect(Payment::query()->sole()->mode)->toBe(PaymentMode::Charge);
    });

    it('offers no gateway that is off or not installed, nor in production one in test mode', function () {
        cashDesk();
        $off = PaymentGateway::factory()->create(['type' => 'scripted', 'is_active' => false]);
        $gone = PaymentGateway::factory()->create(['type' => 'gone']);
        $test = PaymentGateway::factory()->create(['type' => 'scripted', 'test_mode' => true]);
        $try = fn (PaymentGateway $gateway): Testable => paymentsList()->callAction('create', ['gateway' => (string) $gateway->id, 'amount' => '10', 'currency' => 'UAH', 'description' => 'Deposit'], placement: 'header');

        $try($off)->assertHasActionErrors(['gateway']);
        $try($gone)->assertHasActionErrors(['gateway']);
        $try($test)->assertHasNoActionErrors();

        app()->detectEnvironment(fn (): string => 'production');
        $try($test)->assertHasActionErrors(['gateway']);
        expect(Payment::query()->count())->toBe(1);
    });

    it('explains itself when there is no gateway to pay through', function () {
        cashDesk();
        $this->gateway->delete();
        paymentsList()->mountAction('create', placement: 'header')->assertSee(__('hata::payments.create.no_gateway'))->callMountedAction()->assertForbidden();
    });
});

describe('the card', function () {
    it('shows the money, the attempts and the history with who did what', function () {
        $user = cashDesk();
        $payment = paidByTest();
        app(Cashier::class)->refund($payment, 2500, $user);

        $page = paymentCard($payment)->assertSee(['Order 1024', 'Card', $user->name, __('hata::payments.events.refund_asked'), __('hata::payments.events.refunded'), $payment->attempts()->sole()->external_id]);
        expect(moneyOf($page->html()))->toContain('100.00')->toContain('25.00');
    });

    it('writes money of another currency in that currency, and leaves the sum out where only its number is known', function () {
        cashDesk(['view']);
        $payment = Payment::factory()->create();
        $payment->events()->create(['type' => PaymentEventType::Paid, 'amount' => 700, 'code' => 'USD']);
        $payment->events()->create(['type' => PaymentEventType::Paid, 'amount' => 4300, 'code' => '840']);

        $page = paymentCard($payment)->assertSee(__('hata::payments.history.code', ['code' => '840']));
        expect(moneyOf($page->html()))->toContain('$7.00')->not->toContain('43.00');
    });

    it('gives the link of a pending payment alone', function () {
        cashDesk(['view']);
        $pending = Payment::factory()->create();
        $paid = paidByTest();

        paymentCard($pending)->assertSeeHtml(hata_payment_url($pending));
        paymentCard($paid)->assertDontSeeHtml(hata_payment_url($paid));
    });

    it('names the record, also one that is gone', function () {
        cashDesk(['view']);
        $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
        $payment = app(Cashier::class)->request($booking, PaymentGateway::factory()->create(), PaymentMode::Charge);

        paymentCard($payment)->assertSee('Booking #'.$booking->id);
        $booking->forceDelete();
        paymentCard($payment)->assertSee(__('hata::payments.details.subject_gone'));
        $payment->forceFill(['subject_type' => 'gone_package'])->save();
        paymentCard($payment)->assertSee(__('hata::payments.details.subject_gone'));
    });

    it('is opened from the bell when a hold ends soon', function () {
        $user = cashDesk(['view']);
        $payment = paidByTest(PaymentMode::Hold);
        $payment->forceFill(['held_until' => now()->addHours(5)])->save();

        app(PaymentsCheck::class)->warn();
        expect(json_encode($user->notifications()->sole()->data, JSON_UNESCAPED_SLASHES))->toContain("/admin/payments/{$payment->id}/edit");
    });
});

describe('moving money', function () {
    it('offers only what the state and the service allow', function () {
        cashDesk();
        $check = function (Payment $payment, array $shown): void {
            foreach (['capture', 'release', 'refund', 'refresh', 'cancel'] as $action) {
                in_array($action, $shown, true)
                    ? paymentCard($payment)->assertActionVisible($action, placement: 'header')
                    : paymentCard($payment)->assertActionHidden($action, placement: 'header');
            }
        };

        $check(Payment::factory()->create(), ['cancel']);
        $check(paidByTest(PaymentMode::Hold), ['capture', 'release', 'refresh']);
        $check(paidByTest(), ['refund', 'refresh']);

        // the service was asked and has not confirmed
        $busy = paidByTest();
        $busy->forceFill(['operation' => PaymentOperation::Refund, 'operation_amount' => 100, 'operation_at' => now()])->save();
        $check($busy, ['refresh']);
        paymentCard($busy)->assertSee(__('hata::payments.operations.refund'));

        // a service that gives nothing back
        $lean = Payment::factory()->create(['gateway_id' => PaymentGateway::factory()->create(['type' => 'lean']), 'state' => PaymentState::Paid, 'captured_amount' => 10000]);
        PaymentAttempt::query()->create(['payment_id' => $lean->id, 'reference' => 'r1', 'state' => AttemptState::Paid, 'amount' => 10000, 'captured_amount' => 10000]);
        $check($lean, ['refresh']);

        $gone = Payment::factory()->create(['gateway_id' => PaymentGateway::factory()->create(['type' => 'gone']), 'state' => PaymentState::Held]);
        $check($gone, []);
    });

    it('captures a part of what is held', function () {
        $user = cashDesk();
        $payment = paidByTest(PaymentMode::Hold);

        paymentCard($payment)->mountAction('capture', placement: 'header')->assertActionDataSet(['amount' => 100])
            ->setActionData(['amount' => '150'])->callMountedAction()->assertHasActionErrors(['amount'])
            ->setActionData(['amount' => '75.5'])->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('hata::payments.done.capture'));

        expect($payment->refresh()->only(['state', 'captured_amount']))->toBe(['state' => PaymentState::Paid, 'captured_amount' => 7550])
            ->and($payment->events()->where('type', PaymentEventType::CaptureAsked)->sole()->user_id)->toBe($user->id);
    });

    it('releases what is held', function () {
        cashDesk();
        $payment = paidByTest(PaymentMode::Hold);

        paymentCard($payment)->callAction('release', placement: 'header')->assertNotified(__('hata::payments.done.release'));
        expect($payment->refresh()->state)->toBe(PaymentState::Released);
    });

    it('asks how much to refund and refuses more than is left', function () {
        cashDesk();
        $payment = paidByTest();

        paymentCard($payment)->mountAction('refund', placement: 'header')->assertActionDataSet(['amount' => 100])
            ->setActionData(['amount' => '30'])->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('hata::payments.done.refund'));
        expect($payment->refresh()->refunded_amount)->toBe(3000);

        paymentCard($payment)->mountAction('refund', placement: 'header')->assertActionDataSet(['amount' => 70])
            ->setActionData(['amount' => '70.01'])->callMountedAction()->assertHasActionErrors(['amount']);
        paymentCard($payment)->callAction('refund', ['amount' => ''], placement: 'header')->assertHasActionErrors(['amount']);
        expect($payment->refresh()->refunded_amount)->toBe(3000);
    });

    it('gives back only the whole sum where the service cannot do a part', function () {
        cashDesk();
        $gateway = PaymentGateway::factory()->create(['type' => 'scripted']);
        $payment = app(Cashier::class)->create($gateway, 5000, 'UAH', 'Order 5', PaymentMode::Charge, 'en', null);
        app(Cashier::class)->start($payment);
        $reference = $payment->attempts()->sole()->reference;
        app(Cashier::class)->apply($gateway, new Notice($reference, null, AttemptState::Paid, 5000, 'UAH', captured: 5000));

        paymentCard($payment)->mountAction('refund', placement: 'header')->assertDontSee(__('hata::payments.refund.amount'))->callMountedAction();
        expect(ScriptedProvider::given('refund'))->toBe([[$reference, 5000]]);
    });

    it('says what the service said, and that no answer is not a no', function () {
        cashDesk();
        $gateway = PaymentGateway::factory()->create(['type' => 'scripted']);
        $payment = app(Cashier::class)->create($gateway, 5000, 'UAH', 'Order 5', PaymentMode::Charge, 'en', null);
        app(Cashier::class)->start($payment);
        app(Cashier::class)->apply($gateway, new Notice($payment->attempts()->sole()->reference, null, AttemptState::Paid, 5000, 'UAH', captured: 5000));

        ScriptedProvider::$on['refund'] = fn () => throw PaymentFailed::because('refused');
        paymentCard($payment)->callAction('refund', placement: 'header')->assertNotified(toastOf('danger', __('hata::payments.failed.refund')));
        expect($payment->refresh()->operation)->toBeNull();

        ScriptedProvider::$on['refund'] = fn () => throw new RuntimeException('top-secret');
        paymentCard($payment)->callAction('refund', placement: 'header')->assertNotified(toastOf('warning', __('hata::payments.asked')))->assertDontSee('top-secret');
        expect($payment->refresh()->operation)->toBe(PaymentOperation::Refund);
    });

    it('asks the service where the payment stands', function () {
        cashDesk();
        $gateway = PaymentGateway::factory()->create(['type' => 'scripted']);
        $payment = app(Cashier::class)->create($gateway, 5000, 'UAH', 'Order 5', PaymentMode::Charge, 'en', null);
        app(Cashier::class)->start($payment);
        ScriptedProvider::$on['status'] = fn (PaymentAttempt $attempt) => new Notice($attempt->reference, null, AttemptState::Paid, 5000, 'UAH', captured: 5000);

        paymentCard($payment)->callAction('refresh', placement: 'header')->assertNotified(__('hata::payments.done.refresh'))->assertSee(__('hata::payments.states.paid'));

        ScriptedProvider::$on['status'] = fn () => throw new RuntimeException('top-secret');
        paymentCard($payment)->callAction('refresh', placement: 'header')->assertNotified(toastOf('danger', __('hata::payments.failed.refresh')))->assertDontSee('top-secret');
    });

    it('cancels one nobody has paid, so its link pays no more', function () {
        cashDesk();
        $payment = Payment::factory()->create();

        paymentCard($payment)->callAction('cancel', placement: 'header')->assertNotified(__('hata::payments.done.cancel'))->assertDontSeeHtml(hata_payment_url($payment));
        expect($payment->refresh()->state)->toBe(PaymentState::Cancelled);
    });

    it('refuses every forged action without payments.manage', function () {
        $held = paidByTest(PaymentMode::Hold);
        $paid = paidByTest();
        $pending = Payment::factory()->create();
        cashDesk(['view']);

        foreach ([['capture', $held], ['release', $held], ['refund', $paid], ['refresh', $paid], ['cancel', $pending]] as [$action, $payment]) {
            paymentCard($payment)->assertActionHidden($action, placement: 'header')->mountAction($action, placement: 'header')->assertForbidden();
        }

        expect($held->refresh()->state)->toBe(PaymentState::Held)->and($paid->refresh()->refunded_amount)->toBe(0)->and($pending->refresh()->state)->toBe(PaymentState::Pending);
    });
});

it('offers the common currencies first, with the hryvnia chosen', function () {
    cashDesk();
    PaymentGateway::factory()->create(['type' => 'test']);

    $html = paymentsList()->mountAction('create', placement: 'header')->assertActionDataSet(['currency' => 'UAH'])->html();

    preg_match_all('/<option[^>]*value="([A-Z]{3})"/', $html, $found);
    expect(array_slice($found[1], 0, 4))->toBe(['UAH', 'USD', 'EUR', 'PLN']);
});

it('has its places in the menu, each for its own permission', function () {
    cashDesk(['view']);
    $this->get('/admin/payments')->assertOk()->assertSee(__('hata::navigation.payments'))->assertDontSee('/admin/payment-gateways"', false);
});
