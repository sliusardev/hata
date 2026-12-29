<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * LiqPay for a test: answers the calls (`$answers`, by `action`) and signs its notices.
 */
final class LiqPayServer
{
    public const string PUBLIC_KEY = 'sandbox_i1';

    public const string PRIVATE_KEY = 'sandbox_secret';

    public const array SETTINGS = ['public_key' => self::PUBLIC_KEY, 'private_key' => self::PRIVATE_KEY];

    /**
     * @var array<string, array{0: array<string, mixed>, 1?: int}>
     */
    public array $answers = [];

    public function __construct()
    {
        $this->answers = [
            'status' => [['result' => 'error', 'status' => 'error', 'err_code' => 'payment_not_found']],
            'hold_completion' => [['result' => 'ok', 'status' => 'success']],
            'refund' => [['result' => 'ok', 'status' => 'reversed', 'wait_amount' => false]],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $call = $request->url() === 'https://www.liqpay.ua/api/request' ? self::read($request->data())['action'] : '';

            return isset($this->answers[$call]) ? Http::response($this->answers[$call][0], $this->answers[$call][1] ?? 200) : Http::response([], 404);
        });
    }

    /**
     * As LiqPay and its SDKs sign: SHA-1 of the private key around the data.
     *
     * @param  array<string, mixed>  $data
     * @return array{data: string, signature: string}
     */
    public static function pack(array $data): array
    {
        $encoded = base64_encode(json_encode($data));

        return ['data' => $encoded, 'signature' => base64_encode(sha1(self::PRIVATE_KEY.$encoded.self::PRIVATE_KEY, true))];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public static function read(array $fields): array
    {
        return json_decode(base64_decode($fields['data']), true);
    }

    /**
     * What the `status` call answers and a notice holds.
     *
     * @return array<string, mixed>
     */
    public static function order(PaymentAttempt $attempt, string $status, mixed ...$more): array
    {
        return ['result' => 'ok', 'public_key' => self::PUBLIC_KEY, 'order_id' => $attempt->reference, 'status' => $status, 'amount' => intdiv($attempt->amount, 100), 'currency' => 'UAH', ...$more];
    }

    /**
     * @param  array<string, string>  $fields  as `pack()` gives them
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $fields): TestResponse
    {
        return $test->call('POST', '/pay/notify/'.$gateway->key, $fields);
    }

    /**
     * The data of the calls of an action, in order.
     *
     * @return list<array<string, mixed>>
     */
    public static function sent(string $action): array
    {
        return Http::recorded()->map(fn (array $pair): array => self::read($pair[0]->data()))->where('action', $action)->values()->all();
    }
}
