<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Paddle for a test, live and sandbox alike: answers the calls (`$answers`, by name: `create`, `transaction`, `cancel`,
 * `adjustments`, `refund`, `events`) and signs its notices.
 */
final class PaddleServer
{
    public const string SECRET = 'pdl_ntfset_hata';

    public const array SETTINGS = [
        'api_key' => 'pdl_sdbx_apikey_hata',
        'client_token' => 'test_client_hata',
        'webhook_secret' => self::SECRET,
        'tax_category' => 'digital-goods',
    ];

    public const string TRANSACTION = 'txn_1';

    public const string ITEM = 'txnitm_1';

    /**
     * @var array<string, array{0: array<string, mixed>, 1?: int}>
     */
    public array $answers = [];

    public function __construct()
    {
        $this->answers = [
            'create' => [['data' => ['id' => self::TRANSACTION, 'status' => 'ready']], 201],
            'transaction' => [['data' => ['id' => self::TRANSACTION, 'status' => 'ready']]],
            'cancel' => [['data' => ['id' => self::TRANSACTION, 'status' => 'canceled']]],
            'adjustments' => [['data' => []]],
            'refund' => [['data' => ['id' => 'adj_1', 'status' => 'pending_approval']], 201],
            'events' => [['data' => []]],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $call = self::callOf($request);

            return isset($this->answers[$call]) ? Http::response($this->answers[$call][0], $this->answers[$call][1] ?? 200) : Http::response([], 404);
        });
    }

    /**
     * A transaction as Paddle gives it.
     *
     * @return array{data: array<string, mixed>}
     */
    public static function transaction(PaymentAttempt $attempt, string $status, ?int $grandTotal = null): array
    {
        return ['data' => [
            'id' => self::TRANSACTION,
            'status' => $status,
            'currency_code' => $attempt->payment->currency,
            'custom_data' => ['reference' => $attempt->reference],
            'items' => [['quantity' => 1, 'price' => ['unit_price' => ['amount' => (string) $attempt->amount, 'currency_code' => $attempt->payment->currency]]]],
            'details' => [
                'totals' => ['grand_total' => (string) ($grandTotal ?? $attempt->amount)],
                'line_items' => [['id' => self::ITEM]],
            ],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function adjustment(int $total, string $status = 'approved', string $action = 'refund'): array
    {
        return ['action' => $action, 'status' => $status, 'totals' => ['total' => (string) $total]];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $data, string $type = 'transaction.completed', ?string $signature = null): TestResponse
    {
        $body = json_encode(['event_id' => 'evt_1', 'event_type' => $type, 'data' => $data]);

        return $test->call('POST', '/pay/notify/'.$gateway->key, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PADDLE_SIGNATURE' => $signature ?? self::signature($body),
        ], content: $body);
    }

    public static function signature(string $body, ?int $at = null, string $secret = self::SECRET): string
    {
        $at ??= now()->getTimestamp();

        return 'ts='.$at.';h1=old;h1='.hash_hmac('sha256', $at.':'.$body, $secret);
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
        if (preg_match('#\Ahttps://(sandbox-)?api\.paddle\.com/([^?]+)#', $request->url(), $found) !== 1) {
            return '';
        }

        $path = $found[2];

        return match (true) {
            $path === 'transactions' => 'create',
            str_starts_with($path, 'transactions/') => $request->method() === 'PATCH' ? 'cancel' : 'transaction',
            $path === 'adjustments' => $request->method() === 'POST' ? 'refund' : 'adjustments',
            $path === 'event-types' => 'events',
            default => $path,
        };
    }
}
