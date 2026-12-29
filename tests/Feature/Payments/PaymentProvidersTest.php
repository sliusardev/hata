<?php

use Hata\Hata;
use Hata\Payments\AttemptState;
use Hata\Payments\Currency;
use Hata\Payments\FormPost;
use Hata\Payments\NextStep;
use Hata\Payments\Notice;
use Hata\Payments\PaymentProviderEntry;
use Hata\Payments\PaymentProviders;
use Hata\Payments\ProviderView;
use Hata\Payments\Redirect;
use Hata\Payments\TestProvider;
use Hata\Testing\PaymentProviderContract;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Fixtures\Payments\LeanProvider;
use Tests\Fixtures\Payments\ScriptedProvider;

uses(PaymentProviderContract::class);

it('holds the providers of Hata and the ones of the config, in order', function () {
    config(['hata.payments.providers' => [LeanProvider::class]]);
    app()->forgetInstance(PaymentProviders::class);

    expect(Hata::payments()->types())->toBe(['monobank', 'wayforpay', 'liqpay', 'stripe', 'paypal', 'paddle', 'lean', 'test'])
        ->and(Hata::payments()->provider('lean'))->toBeInstanceOf(LeanProvider::class)
        ->and(Hata::payments()->label('lean'))->toBe('Lean')
        ->and(Hata::payments()->provider('gone'))->toBeNull()
        ->and(Hata::payments()->label('gone'))->toBe('gone');
});

it('has no test provider in production', function () {
    app()->forgetInstance(PaymentProviders::class);
    app()->detectEnvironment(fn (): string => 'production');

    expect(Hata::payments()->provider('test'))->toBeNull();
});

it('refuses a class that is no provider, and a key that is not its type', function () {
    expect(fn () => Hata::payments()->add(stdClass::class))->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new PaymentProviders)->add(new PaymentProviderEntry('other', LeanProvider::class))->all())->toThrow(LogicException::class, 'not the type');
});

it('holds the contract: the test provider', function () {
    $forged = app(TestProvider::class)->noticeRequest('any');
    $forged->headers->set('X-Signature', 'forged');

    $this->assertPaymentProvider(TestProvider::class, forged: $forged);
});

it('holds the contract: the fixtures', function () {
    $this->assertPaymentProvider(LeanProvider::class);
    $this->assertPaymentProvider(ScriptedProvider::class, secrets: ['token']);
});

it('finds in the contract a secret that is shown, and a forged notice that is believed', function () {
    expect(fn () => $this->assertPaymentProvider(ScriptedProvider::class, secrets: ['token', 'shop']))->toThrow(AssertionFailedError::class)
        ->and(fn () => $this->assertPaymentProvider(TestProvider::class, forged: app(TestProvider::class)->noticeRequest('any')))->toThrow(AssertionFailedError::class)
        ->and(fn () => $this->assertPaymentProvider(TestProvider::class, forged: null))->toThrow(AssertionFailedError::class);
});

it('leaves out a notice of the test provider about nothing it knows', function () {
    $provider = app(TestProvider::class);

    expect($provider->notice($provider->noticeRequest('unknown'), []))->toBeNull()
        ->and($provider->acknowledge(new Notice('a', null, AttemptState::Paid), [])->getStatusCode())->toBe(200);
});

it('keeps each next step through the attempt', function (NextStep $step) {
    $again = NextStep::fromArray(json_decode(json_encode($step->toArray()), true));

    expect($again)->toBeInstanceOf($step::class)->and($again->toArray())->toBe($step->toArray());
})->with([
    'an address' => [new Redirect('https://pay.test/1')],
    'a form' => [new FormPost('https://pay.test', ['data' => 'x', 'names' => ['a', 'b']])],
    'a view' => [new ProviderView('shop::widget', ['price' => 10])],
]);

it('knows no step in what is none, and refuses an external id it could not store', function () {
    expect(NextStep::fromArray([]))->toBeNull()
        ->and(fn () => new Redirect('https://pay.test', str_repeat('x', 101)))->toThrow(InvalidArgumentException::class);
});

it('knows how many decimals a currency has', function (string $code, int $decimals) {
    expect(Currency::decimals($code))->toBe($decimals);
})->with([['UAH', 2], ['usd', 2], ['JPY', 0], ['KWD', 3]]);

it('writes an amount as people do', function (int $amount, string $code, string $locale, string $text) {
    expect(preg_replace('/\s/u', ' ', Currency::format($amount, $code, $locale)))->toBe($text);
})->with([[123450, 'UAH', 'uk', '1 234,50 ₴'], [500, 'JPY', 'en', '¥500'], [1500, 'KWD', 'en', 'KWD 1.500']]);

it('takes an amount as a person types it, and none finer than the currency', function (int|float $typed, string $code, ?int $minor) {
    expect(Currency::toMinor($typed, $code))->toBe($minor);

    if ($minor !== null) {
        expect(Currency::toMajor($minor, $code))->toEqual($typed);
    }
})->with([[1234.5, 'UAH', 123450], [0.29, 'UAH', 29], [19.99, 'EUR', 1999], [999999999.99, 'UAH', 99999999999], [10.555, 'UAH', null], [500, 'JPY', 500], [1.5, 'JPY', null], [1.234, 'KWD', 1234]]);

it('names the currencies in use in the language of the admin', function () {
    expect(Currency::names('uk')['UAH'])->toBe('UAH, українська гривня')
        ->and(Currency::names('en'))->toHaveKeys(Currency::codes())->not->toHaveKey('XXX');
});
