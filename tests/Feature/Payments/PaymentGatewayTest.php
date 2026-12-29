<?php

use Hata\Exceptions\ProtectedActionException;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(RefreshDatabase::class);

beforeEach(fn () => Hata::payments()->add(ScriptedProvider::class)->add(LeanProvider::class));

it('gets a key of its own and keeps its settings encrypted and out of what is printed', function () {
    $gateway = PaymentGateway::factory()->create(['type' => 'scripted', 'settings' => ['token' => 'secret-token']]);

    expect($gateway->key)->toHaveLength(26)
        ->and($gateway->refresh()->is_active)->toBeTrue()
        ->and($gateway->test_mode)->toBeFalse()
        ->and($gateway->readSettings())->toBe(['token' => 'secret-token'])
        ->and(DB::table('payment_gateways')->value('settings'))->not->toContain('secret-token')
        ->and($gateway->toJson())->not->toContain('settings');
});

it('keeps a stored token when none is given', function () {
    $gateway = PaymentGateway::factory()->create(['type' => 'scripted', 'settings' => ['shop' => 'one', 'token' => 'kept']]);

    $gateway->mergeSettings(['shop' => 'two'])->save();

    expect($gateway->refresh()->readSettings())->toBe(['shop' => 'two', 'token' => 'kept']);
});

it('says that settings of another key cannot be read, and takes new ones', function () {
    $gateway = PaymentGateway::factory()->create(['type' => 'scripted']);
    DB::table('payment_gateways')->update(['settings' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('{"token":"old"}')]);

    expect(fn () => $gateway->refresh()->readSettings())->toThrow(DecryptException::class);

    $gateway->refresh()->mergeSettings(['token' => 'new'])->save();

    expect($gateway->refresh()->readSettings())->toBe(['token' => 'new']);
});

it('sends the goods only where the provider takes them and the switch is on', function () {
    $of = fn (string $type, array $settings): bool => PaymentGateway::factory()->create(['type' => $type, 'settings' => $settings])->sendsLines();

    expect($of('scripted', [PaymentGateway::SEND_LINES => true]))->toBeTrue()
        ->and($of('scripted', []))->toBeFalse()
        ->and($of('lean', [PaymentGateway::SEND_LINES => true]))->toBeFalse()
        ->and($of('gone', [PaymentGateway::SEND_LINES => true]))->toBeFalse();
});

it('cannot be deleted with payments, past its model either', function () {
    $gateway = PaymentGateway::factory()->create();
    $unused = PaymentGateway::factory()->create();
    Payment::factory()->for($gateway, 'gateway')->create();

    $unused->delete();

    expect(fn () => $gateway->delete())->toThrow(ProtectedActionException::class, __('hata::payments.errors.gateway_has_payments'))
        ->and(PaymentGateway::query()->pluck('id')->all())->toBe([$gateway->id])
        ->and(fn () => DB::transaction(fn () => DB::table('payment_gateways')->delete()))->toThrow(QueryException::class);
});
