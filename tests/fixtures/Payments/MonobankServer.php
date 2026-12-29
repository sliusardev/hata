<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

/**
 * monobank for a test: answers the calls (`$answers`, by the end of the address), keeps them, and signs its notices with
 * a key made in the test.
 */
final class MonobankServer
{
    public const string TOKEN = 'secret-token';

    /**
     * @var array<string, array{0: array<string, mixed>, 1?: int}>
     */
    public array $answers = [];

    private OpenSSLAsymmetricKey $key;

    public function __construct()
    {
        $this->newKey();
        $this->answers = [
            'invoice/create' => [['invoiceId' => 'p2_1', 'pageUrl' => 'https://pay.mbnk.biz/p2_1']],
            'invoice/finalize' => [['status' => 'success']],
            'invoice/cancel' => [['status' => 'processing', 'createdDate' => '2026-12-29T10:00:00Z', 'modifiedDate' => '2026-12-29T10:00:00Z']],
            'invoice/remove' => [[]],
            'merchant/details' => [['merchantId' => '12o4Vv7EWy', 'merchantName' => 'Shop', 'edrpou' => '4242424242']],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = str_replace('https://api.monobank.ua/api/', '', strtok($request->url(), '?'));
            $call = str_replace('merchant/invoice/', 'invoice/', $path);

            if ($call === 'merchant/pubkey') {
                return Http::response(['key' => $this->publicKey()]);
            }

            return isset($this->answers[$call]) ? Http::response($this->answers[$call][0], $this->answers[$call][1] ?? 200) : Http::response(['errCode' => 'NOT_FOUND'], 404);
        });
    }

    public function newKey(): void
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    public function publicKey(): string
    {
        return base64_encode(openssl_pkey_get_details($this->key)['key']);
    }

    public function sign(string $body): string
    {
        openssl_sign($body, $signature, $this->key, OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }

    /**
     * What `invoice/status` answers and a notice holds.
     *
     * @return array<string, mixed>
     */
    public static function invoice(PaymentAttempt $attempt, string $status, mixed ...$more): array
    {
        return [
            'invoiceId' => 'p2_1',
            'status' => $status,
            'amount' => $attempt->amount,
            'ccy' => 980,
            'createdDate' => '2026-12-29T09:00:00Z',
            'modifiedDate' => '2026-12-29T10:00:00Z',
            'reference' => $attempt->reference,
            ...$more,
        ];
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $invoice, ?string $signature = null): TestResponse
    {
        $body = json_encode($invoice);

        return $test->call('POST', '/pay/notify/'.$gateway->key, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGN' => $signature ?? $this->sign($body),
        ], content: $body);
    }

    /**
     * The bodies of the calls to an address, in order.
     *
     * @return list<array<string, mixed>>
     */
    public static function sent(string $call): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/'.$call))
            ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }
}
