<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * WayForPay for a test: answers the calls (`$answers`, by `transactionType`, the payment page as `purchase`) and signs its
 * notices.
 */
final class WayForPayServer
{
    public const string ACCOUNT = 'test_merch';

    public const string SECRET = 'secret-key';

    public const array SETTINGS = ['merchant_account' => self::ACCOUNT, 'secret_key' => self::SECRET];

    /**
     * @var array<string, array{0: array<string, mixed>, 1?: int}>
     */
    public array $answers = [];

    public function __construct()
    {
        $this->answers = [
            'purchase' => [['url' => 'https://secure.wayforpay.com/page?vkh=1']],
            'SETTLE' => [['reason' => 'Ok', 'reasonCode' => 1100]],
            'REFUND' => [['transactionStatus' => 'Refunded', 'reasonCode' => 1100]],
            'CHECK_STATUS' => [['reason' => 'Order Not Found', 'reasonCode' => 1127, 'transactionStatus' => 'Declined', 'amount' => '', 'currency' => '', 'refundAmount' => 0]],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $call = match (true) {
                str_starts_with($request->url(), 'https://secure.wayforpay.com/pay') => 'purchase',
                $request->url() === 'https://api.wayforpay.com/api' => (string) ($request->data()['transactionType'] ?? ''),
                default => '',
            };

            return isset($this->answers[$call]) ? Http::response($this->answers[$call][0], $this->answers[$call][1] ?? 200) : Http::response([], 404);
        });
    }

    /**
     * @param  list<mixed>  $values
     */
    public static function sign(array $values): string
    {
        return hash_hmac('md5', implode(';', $values), self::SECRET);
    }

    /**
     * What `CHECK_STATUS` answers and a notice holds.
     *
     * @return array<string, mixed>
     */
    public static function order(PaymentAttempt $attempt, string $status, mixed ...$more): array
    {
        $order = [
            'merchantAccount' => self::ACCOUNT,
            'orderReference' => $attempt->reference,
            'amount' => intdiv($attempt->amount, 100),
            'currency' => 'UAH',
            'authCode' => '541963',
            'cardPan' => '41****8217',
            'transactionStatus' => $status,
            'reasonCode' => 1100,
            ...$more,
        ];

        return ['merchantSignature' => self::sign(array_map(fn (string $name): mixed => $order[$name] ?? '', ['merchantAccount', 'orderReference', 'amount', 'currency', 'authCode', 'cardPan', 'transactionStatus', 'reasonCode'])), ...$order];
    }

    /**
     * @param  array<string, mixed>  $order
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $order): TestResponse
    {
        return $test->call('POST', '/pay/notify/'.$gateway->key, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($order));
    }

    /**
     * The bodies of the calls of a type, in order.
     *
     * @return list<array<string, mixed>>
     */
    public static function sent(string $call): array
    {
        return Http::recorded(fn (Request $request): bool => $call === 'purchase'
            ? str_starts_with($request->url(), 'https://secure.wayforpay.com/pay')
            : ($request->data()['transactionType'] ?? null) === $call)
            ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }
}
