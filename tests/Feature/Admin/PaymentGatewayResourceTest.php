<?php

use App\Models\User;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\ChecksSettings;
use Hata\Payments\MonobankProvider;
use Hata\Payments\PaymentAddresses;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    ScriptedProvider::reset();
    Hata::payments()->add(ScriptedProvider::class)->add(LeanProvider::class);
    Http::preventStrayRequests();
});

function gatewaysPage(array $abilities = ['view', 'create', 'edit', 'delete']): Testable
{
    test()->actingAs(User::factory()->withPermissions(['admin.access', ...array_map(fn (string $ability): string => "payment-gateways.{$ability}", $abilities)])->create());

    return Livewire::test('hata::admin.resources.index', ['resource' => 'payment-gateways']);
}

function monobankGateway(array $attributes = []): PaymentGateway
{
    return PaymentGateway::factory()->create(['name' => 'Main', 'type' => 'monobank', 'settings' => ['token' => 'top-secret'], ...$attributes]);
}

it('is for its own permissions, which the admin has and the editor has not', function () {
    $this->actingAs(User::factory()->withRole('editor')->create())->get('/admin/payment-gateways')->assertForbidden();
    $this->actingAs(User::factory()->withRole('admin')->create())->get('/admin/payment-gateways')->assertOk()->assertSee(__('hata::payments.gateways.empty.heading'));
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'payments.view', 'payments.manage'])->create())->get('/admin/payment-gateways')->assertForbidden();
    expect(Route::has('admin.payment-gateways.create'))->toBeFalse()->and(Route::has('admin.payment-gateways.edit'))->toBeFalse();
});

it('has an action for each registered service', function () {
    $page = gatewaysPage()->assertSee([__('hata::payments.gateways.add'), 'monobank', 'Scripted']);

    foreach (['addMonobank', 'addTest', 'addScripted', 'addLean'] as $action) {
        $page->assertActionVisible($action, placement: 'header');
    }

    gatewaysPage(['view'])->assertDontSee(__('hata::payments.gateways.add'));
});

it('warns at the token that test money counts as real without the test mode', function (string $locale) {
    app()->setLocale($locale);

    gatewaysPage()->mountAction('addMonobank', placement: 'header')
        ->assertSeeText(__('hata::payments.monobank.token_hint'))
        ->assertSeeText(['en' => 'test money counts as real', 'uk' => 'тестові гроші вважатимуться справжніми'][$locale]);
})->with(['en', 'uk']);

it('adds one', function () {
    gatewaysPage()->mountAction('addMonobank', placement: 'header')->callMountedAction()->assertHasActionErrors(['gateway_name', 'token']);
    gatewaysPage()->callAction('addMonobank', ['gateway_name' => 'Shop', 'token' => 'top-secret', 'gateway_test_mode' => true, 'send_lines' => true], placement: 'header')
        ->assertHasNoActionErrors()->assertSee('Shop')->assertDontSee('top-secret');

    $gateway = PaymentGateway::query()->sole();
    expect($gateway->only(['name', 'type', 'is_active', 'test_mode']))->toBe(['name' => 'Shop', 'type' => 'monobank', 'is_active' => true, 'test_mode' => true])
        ->and($gateway->readSettings())->toEqualCanonicalizing(['token' => 'top-secret', 'send_lines' => true])
        ->and($gateway->sendsLines())->toBeTrue();
});

it('offers the receipt switch and the notice address only where the service can use them', function () {
    $monobank = monobankGateway();
    $lean = PaymentGateway::factory()->create(['type' => 'lean']);

    gatewaysPage()->mountAction('edit', record: $monobank)->assertSee(__('hata::payments.gateways.send_lines'))->assertSeeHtml(PaymentAddresses::notify($monobank));
    gatewaysPage()->mountAction('edit', record: $lean)->assertDontSee(__('hata::payments.gateways.send_lines'))->assertDontSeeHtml(PaymentAddresses::notify($lean));
});

it('never sends a stored token to the browser and keeps it when the field stays empty', function () {
    $gateway = monobankGateway();
    $page = gatewaysPage()->mountAction('edit', record: $gateway)->assertActionDataSet(['gateway_name' => 'Main', 'token' => ''])->assertSeeHtml(__('hata::payments.gateways.secret_kept'));
    expect($page->html().json_encode($page->snapshot))->not->toContain('top-secret');

    $page->setActionData(['gateway_name' => 'Second', 'gateway_is_active' => false])->callMountedAction()->assertHasNoActionErrors();
    expect($gateway->refresh()->readSettings()['token'])->toBe('top-secret')
        ->and($gateway->only(['name', 'is_active', 'test_mode']))->toBe(['name' => 'Second', 'is_active' => false, 'test_mode' => false]);

    $page = gatewaysPage()->mountAction('edit', record: $gateway)->setActionData(['token' => 'new-secret'])->callMountedAction()->assertHasNoActionErrors();
    expect($gateway->refresh()->readSettings()['token'])->toBe('new-secret')
        ->and($page->html().json_encode($page->snapshot))->not->toContain('new-secret');
});

it('stays usable when the keys cannot be read', function () {
    $gateway = monobankGateway();
    DB::table('payment_gateways')->update(['settings' => 'not encrypted']);

    gatewaysPage()->assertSee(__('hata::payments.gateways.unreadable'))
        ->callAction('check', record: $gateway)->assertNotified(toastOf('danger', __('hata::payments.gateways.check_failed')));
    gatewaysPage()->mountAction('edit', record: $gateway)->assertSee(__('hata::payments.gateways.unreadable_help'))
        ->setActionData(['token' => 'again'])->callMountedAction()->assertHasNoActionErrors();
    expect($gateway->refresh()->readSettings()['token'])->toBe('again');
});

it('shows one whose service is not installed any more', function () {
    $gateway = PaymentGateway::factory()->create(['type' => 'gone']);

    gatewaysPage()->assertSee('gone')->assertSee(__('hata::payments.gateways.not_installed'))
        ->assertActionHidden('edit', record: $gateway)->assertActionHidden('check', record: $gateway)->assertActionVisible('delete', record: $gateway);
});

it('checks the connection and says how it went, without the key', function () {
    expect(is_subclass_of(MonobankProvider::class, ChecksSettings::class))->toBeTrue();
    $gateway = monobankGateway();

    Http::fake(['*' => Http::sequence()->push(['merchantId' => '1'])->push(['errCode' => 'FORBIDDEN', 'errText' => 'top-secret'], 403)]);
    gatewaysPage()->callAction('check', record: $gateway)->assertNotified(__('hata::payments.gateways.check_passed'));
    gatewaysPage()->callAction('check', record: $gateway)->assertNotified(toastOf('danger', __('hata::payments.gateways.check_failed')))->assertDontSee('top-secret');

    gatewaysPage()->assertActionHidden('check', record: PaymentGateway::factory()->create(['type' => 'lean']));
});

it('is not deleted while it has payments, and says so', function () {
    $gateway = monobankGateway();
    Payment::factory()->create(['gateway_id' => $gateway->id]);

    gatewaysPage()->mountAction('delete', record: $gateway)->assertSee(__('hata::payments.errors.gateway_has_payments'))->callMountedAction()->assertForbidden();
    expect($gateway->fresh())->not->toBeNull();

    $unused = monobankGateway(['name' => 'Unused']);
    gatewaysPage()->callAction('delete', record: $unused);
    expect($unused->fresh())->toBeNull();
});

it('refuses each forged action without its permission', function () {
    $gateway = monobankGateway();

    gatewaysPage(['view'])->mountAction('addMonobank', placement: 'header')->assertForbidden();

    foreach (['edit', 'check', 'delete'] as $action) {
        gatewaysPage(['view', 'create'])->mountAction($action, record: $gateway)->assertForbidden();
    }

    Http::assertNothingSent();
    expect($gateway->fresh())->not->toBeNull();
});

it('says that online payment is off', function () {
    gatewaysPage()->assertDontSee(__('hata::features.payments.off_heading'));
    Hata::features()->switch(['payments' => false]);
    gatewaysPage()->assertSee(__('hata::features.payments.off_heading'));
});

it('lists them with a fixed number of queries', function () {
    gatewaysPage();
    $this->assertListQueriesStable(
        fn (int $count) => PaymentGateway::factory()->count($count)->create()->each(fn (PaymentGateway $gateway) => Payment::factory()->create(['gateway_id' => $gateway->id])),
        fn () => $this->get('/admin/payment-gateways')->assertOk(),
    );
});
