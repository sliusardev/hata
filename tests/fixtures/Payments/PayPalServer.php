<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * PayPal for a test, live and sandbox alike: answers the calls (`$answers`, by name: `token`, `create`, `order`,
 * `capture`, `authorize`, `auth_capture`, `void`, `refund`, `verify`).
 */
final class PayPalServer
{
    public const array SETTINGS = ['client_id' => 'client-hata', 'client_secret' => 'secret-hata', 'webhook_id' => 'WH-1'];

    public const string ORDER = '5O190127TN364715T';

    public const string AUTHORIZATION = 'AUTH-1';

    public const string CAPTURE = 'CAP-1';

    public const array HEADERS = [
        'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA',
        'HTTP_PAYPAL_CERT_URL' => 'https://api.paypal.com/cert',
        'HTTP_PAYPAL_TRANSMISSION_ID' => 'T-1',
        'HTTP_PAYPAL_TRANSMISSION_SIG' => 'sig',
        'HTTP_PAYPAL_TRANSMISSION_TIME' => '2026-12-29T10:00:00Z',
    ];

    /**
     * @var array<string, array{0: array<string, mixed>|null, 1?: int}>
     */
    public array $answers = [];

    public function __construct()
    {
        $this->answers = [
            'token' => [['access_token' => 'token-1', 'expires_in' => 32400]],
            'create' => [['id' => self::ORDER, 'links' => [
                ['rel' => 'self', 'href' => 'https://api-m.paypal.com/v2/checkout/orders/'.self::ORDER],
                ['rel' => 'payer-action', 'href' => 'https://www.paypal.com/checkoutnow?token='.self::ORDER],
            ]]],
            'order' => [['id' => self::ORDER, 'status' => 'PAYER_ACTION_REQUIRED']],
            'capture' => [['id' => self::ORDER, 'status' => 'COMPLETED']],
            'authorize' => [['id' => self::ORDER, 'status' => 'COMPLETED']],
            'auth_capture' => [['id' => self::CAPTURE]],
            'void' => [null, 204],
            'refund' => [['id' => 'REF-1']],
            'verify' => [['verification_status' => 'SUCCESS']],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $call = self::callOf($request);

            if (! isset($this->answers[$call])) {
                return Http::response([], 404);
            }

            [$body, $status] = [$this->answers[$call][0], $this->answers[$call][1] ?? 200];

            // what a capture or an authorization leaves is what the order is from then on
            if (in_array($call, ['capture', 'authorize'], true) && isset($body['purchase_units'])) {
                $this->answers['order'] = [$body];
            }

            return Http::response($body, $status);
        });
    }

    /**
     * An order as PayPal gives it, with what was taken of it.
     *
     * @param  list<array<string, mixed>>  $captures
     * @param  list<array<string, mixed>>  $authorizations
     * @param  list<array<string, mixed>>  $refunds
     * @return array<string, mixed>
     */
    public static function order(PaymentAttempt $attempt, string $status = 'COMPLETED', array $captures = [], array $authorizations = [], array $refunds = []): array
    {
        return [
            'id' => self::ORDER,
            'status' => $status,
            'purchase_units' => [[
                'custom_id' => $attempt->reference,
                'amount' => self::amount($attempt->amount, $attempt->payment->currency),
                'payments' => array_filter(['captures' => $captures, 'authorizations' => $authorizations, 'refunds' => $refunds]),
            ]],
        ];
    }

    /**
     * @return array{currency_code: string, value: string}
     */
    public static function amount(int $amount, string $currency = 'EUR'): array
    {
        return ['currency_code' => $currency, 'value' => number_format($amount / 100, 2, '.', '')];
    }

    /**
     * @return array<string, mixed>
     */
    public static function capture(string $status = 'COMPLETED', int $amount = 10000): array
    {
        return ['id' => self::CAPTURE, 'status' => $status, 'amount' => self::amount($amount)];
    }

    /**
     * @return array<string, mixed>
     */
    public static function authorization(string $status = 'CREATED'): array
    {
        return ['id' => self::AUTHORIZATION, 'status' => $status, 'amount' => self::amount(10000)];
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $resource, string $type = 'PAYMENT.CAPTURE.COMPLETED', ?array $headers = null): TestResponse
    {
        return $test->call('POST', '/pay/notify/'.$gateway->key, server: ['CONTENT_TYPE' => 'application/json', ...$headers ?? self::HEADERS], content: self::event($resource, $type));
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    public static function event(array $resource, string $type = 'PAYMENT.CAPTURE.COMPLETED'): string
    {
        // a number as PayPal may write it, which a second encoding would not keep
        return '{"id":"WH-EVT-1","event_type":"'.$type.'","create_time":1.50,"resource":'.json_encode($resource).'}';
    }

    /**
     * The calls of a name, in order.
     *
     * @return list<Request>
     */
    public static function sent(string $call): array
    {
        return Http::recorded(fn (Request $request): bool => self::callOf($request) === $call)
            ->map(fn (array $pair): Request => $pair[0])->values()->all();
    }

    private static function callOf(Request $request): string
    {
        if (preg_match('#\Ahttps://api-m(\.sandbox)?\.paypal\.com/(.+)\z#', $request->url(), $found) !== 1) {
            return '';
        }

        $path = $found[2];

        return match (true) {
            $path === 'v1/oauth2/token' => 'token',
            $path === 'v1/notifications/verify-webhook-signature' => 'verify',
            $path === 'v2/checkout/orders' => 'create',
            preg_match('#\Av2/checkout/orders/[^/]+\z#', $path) === 1 => 'order',
            preg_match('#\Av2/checkout/orders/[^/]+/(capture|authorize)\z#', $path, $action) === 1 => $action[1],
            preg_match('#\Av2/payments/authorizations/[^/]+/capture\z#', $path) === 1 => 'auth_capture',
            str_ends_with($path, '/void') => 'void',
            str_ends_with($path, '/refund') => 'refund',
            default => $path,
        };
    }
}
