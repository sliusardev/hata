<?php

use App\Hata\Payments\FastPayProvider;
use Hata\Hata;
use Hata\Payments\AttemptRequest;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentProviders;
use Hata\Payments\Redirect;
use Hata\Testing\PaymentProviderContract;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(PaymentProviderContract::class);

beforeEach(function () {
    $this->originals = [$this->app->path(), $this->app->configPath()];
    $this->root = sys_get_temp_dir().'/make-payment-provider-'.Str::random(12);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    $this->app->useAppPath($this->root.'/app');
    $this->app->useConfigPath($this->root.'/config');
});

afterEach(function () {
    $this->app->useAppPath($this->originals[0]);
    $this->app->useConfigPath($this->originals[1]);
    File::deleteDirectory($this->root);
});

it('writes a provider that registers and keeps the contract, and lists it in the config', function () {
    $this->artisan('hata:payment-provider', ['name' => 'FastPay'])->expectsOutputToContain('Payment provider [fast-pay] created.')->assertSuccessful();

    require $this->root.'/app/Hata/Payments/FastPayProvider.php';
    $config = require $this->root.'/config/hata.php';
    expect($config['payments'])->toBe(['path' => 'pay', 'providers' => [FastPayProvider::class]]);

    config(['hata.payments.providers' => $config['payments']['providers']]);
    app()->forgetInstance(PaymentProviders::class);
    $provider = Hata::payments()->provider('fast-pay');

    expect($provider)->toBeInstanceOf(FastPayProvider::class)->and($provider->label())->toBe('Fast Pay');
    $this->assertPaymentProvider(FastPayProvider::class, ['token']);

    Http::fake(['*' => Http::response(['id' => 'i1', 'url' => 'https://pay.example.com/i1'])]);
    $step = $provider->start(new AttemptRequest('ref1', 100, 'UAH', PaymentMode::Charge, 'Order 1', [], 'en', null, null, 'https://site.test/r', 'https://site.test/n'), ['token' => 'x']);
    expect($step)->toBeInstanceOf(Redirect::class)->and($step->externalId)->toBe('i1');

    $this->artisan('hata:payment-provider', ['name' => 'FastPay'])->assertFailed();
});

it('gives the lines to add by hand when the config has another shape', function () {
    File::put($this->root.'/config/hata.php', "<?php\n\nreturn ['payments' => 'x'];\n");

    $this->artisan('hata:payment-provider', ['name' => 'OtherProvider'])->expectsOutputToContain('Add these lines by hand')->assertSuccessful();
    expect(File::exists($this->root.'/app/Hata/Payments/OtherProvider.php'))->toBeTrue();
});

it('refuses a bad name and one that is taken', function (string $name) {
    $this->artisan('hata:payment-provider', ['name' => $name])->assertFailed();
    expect(File::exists($this->root.'/app'))->toBeFalse();
})->with(['1x', 'Monobank', 'Test', str_repeat('Long', 20)]);
