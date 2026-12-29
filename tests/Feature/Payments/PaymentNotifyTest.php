<?php

use App\Models\Booking;
use Hata\Events\PaymentChanged;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentState;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payments\MonobankServer;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->mono = new MonobankServer;
    $this->gateway = PaymentGateway::factory()->create(['type' => 'monobank', 'settings' => ['token' => MonobankServer::TOKEN]]);
    $booking = Booking::query()->create(['title' => 'Booking 7', 'total' => 10000]);
    $this->payment = app(Cashier::class)->request($booking, $this->gateway, PaymentMode::Charge);
    app(Cashier::class)->start($this->payment);
    $this->attempt = $this->payment->attempts()->sole();
});

it('takes a signed notice, once, without a session', function () {
    Event::fake([PaymentChanged::class]);
    $invoice = MonobankServer::invoice($this->attempt, 'success', finalAmount: 10000);

    $response = $this->mono->notify($this, $this->gateway, $invoice)->assertOk();
    $this->mono->notify($this, $this->gateway, $invoice)->assertOk();

    expect($this->payment->refresh()->state)->toBe(PaymentState::Paid)
        ->and($this->payment->events()->where('type', 'paid')->count())->toBe(1)
        ->and($response->headers->getCookies())->toBe([])
        ->and(MonobankServer::sent('pubkey'))->toHaveCount(1);
    Event::assertDispatchedTimes(PaymentChanged::class, 1);
});

it('refuses a wrong signature, and changes nothing', function (string $signature) {
    $before = $this->attempt->refresh()->getAttributes();

    $this->mono->notify($this, $this->gateway, MonobankServer::invoice($this->attempt, 'success'), $signature)->assertForbidden();

    expect($this->payment->refresh()->state)->toBe(PaymentState::Pending)
        ->and($this->attempt->refresh()->getAttributes())->toBe($before);
})->with(['none' => '', 'no base64' => '***', 'another' => fn () => base64_encode('forged')]);

it('fetches a rotated key anew, and at most once a minute for forged notices', function () {
    $this->mono->notify($this, $this->gateway, MonobankServer::invoice($this->attempt, 'processing'))->assertOk();
    $this->travel(2)->minutes();
    $this->mono->newKey();

    $this->mono->notify($this, $this->gateway, MonobankServer::invoice($this->attempt, 'success'))->assertOk();
    expect($this->payment->refresh()->state)->toBe(PaymentState::Paid)->and(MonobankServer::sent('pubkey'))->toHaveCount(2);

    foreach (range(1, 5) as $time) {
        $this->mono->notify($this, $this->gateway, ['status' => 'success'], 'Zm9yZ2Vk')->assertForbidden();
    }

    expect(MonobankServer::sent('pubkey'))->toHaveCount(2);
});

it('asks for the notice again when the key could not be fetched', function () {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('', 500)]);

    $this->mono->notify($this, $this->gateway, MonobankServer::invoice($this->attempt, 'success'))->assertStatus(503);
    expect($this->payment->refresh()->state)->toBe(PaymentState::Pending);
});

it('takes a notice while the gateway is off', function () {
    $this->gateway->update(['is_active' => false]);

    $this->mono->notify($this, $this->gateway, MonobankServer::invoice($this->attempt, 'success'))->assertOk();
    expect($this->payment->refresh()->state)->toBe(PaymentState::Paid);
});

it('refuses quickly what is about nothing it knows', function () {
    $events = $this->payment->events()->count();
    $unknown = [...MonobankServer::invoice($this->attempt, 'success'), 'reference' => 'nope'];

    $this->mono->notify($this, $this->gateway, $unknown)->assertNotFound();
    $this->post('/pay/notify/'.str_repeat('a', 26))->assertNotFound();
    $this->post('/pay/notify/'.PaymentGateway::factory()->create(['type' => 'gone'])->key)->assertNotFound();

    expect($this->payment->events()->count())->toBe($events)->and(PaymentAttempt::query()->count())->toBe(1);
});

it('leaves out a message that is no invoice', function () {
    $this->mono->notify($this, $this->gateway, ['walletData' => ['status' => 'created']])->assertOk();

    expect($this->payment->refresh()->state)->toBe(PaymentState::Pending);
});

it('refuses a large body before anything else', function () {
    $asked = count(Http::recorded());

    $this->call('POST', '/pay/notify/'.$this->gateway->key, content: str_repeat('x', 64 * 1024 + 1))->assertStatus(413);
    $this->call('POST', '/pay/notify/'.$this->gateway->key, server: ['HTTP_CONTENT_LENGTH' => 1024 * 1024], content: '{}')->assertStatus(413);

    expect(count(Http::recorded()))->toBe($asked);
});

it('refuses a notice when the settings cannot be read any more', function () {
    $body = MonobankServer::invoice($this->attempt, 'success');
    PaymentGateway::query()->toBase()->update(['settings' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('{}')]);

    $this->mono->notify($this, $this->gateway, $body)->assertStatus(503);
    expect(Payment::query()->sole()->state)->toBe(PaymentState::Pending);
});
