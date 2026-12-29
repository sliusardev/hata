<?php

namespace Tests\Fixtures\Payments;

use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Stripe for a test: answers the calls (`$answers`, by name: `create`, `session`, `sessions`, `refunds`, `capture`,
 * `release`, `refund`, `expire`, `balance`) and signs its notices.
 */
final class StripeServer
{
    public const string KEY = 'sk_test_hata';

    public const string SECRET = 'whsec_hata';

    public const array SETTINGS = ['secret_key' => self::KEY, 'webhook_secret' => self::SECRET];

    public const string SESSION = 'cs_test_1';

    public const string INTENT = 'pi_1';

    private const string API = 'https://api.stripe.com/v1/';

    /**
     * @var array<string, array{0: array<string, mixed>, 1?: int}>
     */
    public array $answers = [];

    public function __construct()
    {
        $this->answers = [
            'create' => [['id' => self::SESSION, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']],
            'sessions' => [['data' => [['id' => self::SESSION]]]],
            'refunds' => [['data' => []]],
            'capture' => [['id' => self::INTENT]],
            'release' => [['id' => self::INTENT]],
            'refund' => [['id' => 're_1', 'status' => 'succeeded']],
            'expire' => [['id' => self::SESSION]],
            'balance' => [['object' => 'balance']],
        ];

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $call = self::callOf($request);

            return isset($this->answers[$call]) ? Http::response($this->answers[$call][0], $this->answers[$call][1] ?? 200) : Http::response([], 404);
        });
    }

    /**
     * A Checkout session as Stripe gives it, its intent and latest charge expanded.
     *
     * @param  array<string, mixed>  $more  of the session
     * @return array<string, mixed>
     */
    public static function session(PaymentAttempt $attempt, ?string $intent = null, string $status = 'complete', string $paid = 'paid', int $refunded = 0, ?int $received = null, array $more = []): array
    {
        return [
            'id' => self::SESSION,
            'object' => 'checkout.session',
            'status' => $status,
            'payment_status' => $paid,
            'amount_total' => $attempt->amount,
            'currency' => strtolower($attempt->payment->currency),
            'client_reference_id' => $attempt->reference,
            'payment_intent' => $intent === null ? null : [
                'id' => self::INTENT,
                'status' => $intent,
                'amount_received' => $received ?? ($intent === 'succeeded' ? $attempt->amount : 0),
                'latest_charge' => ['id' => 'ch_1', 'amount_refunded' => $refunded],
            ],
            ...$more,
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public function notify(TestCase $test, PaymentGateway $gateway, array $object, string $type = 'checkout.session.completed', ?string $signature = null, ?int $at = null): TestResponse
    {
        $body = json_encode(['id' => 'evt_1', 'type' => $type, 'data' => ['object' => $object]]);

        return $test->call('POST', '/pay/notify/'.$gateway->key, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature ?? self::signature($body, $at),
        ], content: $body);
    }

    public static function signature(string $body, ?int $at = null, string $secret = self::SECRET): string
    {
        $at ??= now()->getTimestamp();

        return 't='.$at.',v1=old,v1='.hash_hmac('sha256', $at.'.'.$body, $secret);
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
        $path = explode('?', substr($request->url(), strlen(self::API)))[0];
        $post = $request->method() === 'POST';

        return match (true) {
            ! str_starts_with($request->url(), self::API) => '',
            $path === 'checkout/sessions' => $post ? 'create' : 'sessions',
            str_ends_with($path, '/expire') => 'expire',
            str_starts_with($path, 'checkout/sessions/') => 'session',
            str_ends_with($path, '/capture') => 'capture',
            str_ends_with($path, '/cancel') => 'release',
            $path === 'refunds' => $post ? 'refund' : 'refunds',
            default => $path,
        };
    }
}
