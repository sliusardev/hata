<?php

namespace Hata\Payments;

use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * PayPal (https://developer.paypal.com): an order per attempt. The buyer approves it at PayPal and the money is taken,
 * or held, when they come back. A notice only says that something changed, so once PayPal has verified it the order is
 * asked for.
 */
final class PayPalProvider implements ChecksSettings, CompletesOnReturn, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments
{
    private const string LIVE = 'https://api-m.paypal.com';

    private const string SANDBOX = 'https://api-m.sandbox.paypal.com';

    private const int VALID_HOURS = 3;

    /**
     * PayPal guarantees three days, though an authorization lives longer: the warning comes while the money is certain.
     */
    private const int HOLD_DAYS = 3;

    private const int DESCRIPTION_MAX = 127;

    /**
     * Without `HUF` and `TWD`, which PayPal takes only whole.
     */
    private const array CURRENCIES = ['AUD', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'ILS', 'JPY', 'MXN', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD', 'THB', 'USD'];

    private const array TAKEN = ['COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED'];

    private const array NOTICE_HEADERS = [
        'auth_algo' => 'PAYPAL-AUTH-ALGO',
        'cert_url' => 'PAYPAL-CERT-URL',
        'transmission_id' => 'PAYPAL-TRANSMISSION-ID',
        'transmission_sig' => 'PAYPAL-TRANSMISSION-SIG',
        'transmission_time' => 'PAYPAL-TRANSMISSION-TIME',
    ];

    public static function type(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.paypal');
    }

    public function schema(): array
    {
        return [
            TextInput::make('client_id')
                ->label('hata::payments.paypal.client_id')
                ->helperText('hata::payments.paypal.client_id_hint')
                ->required()
                ->maxLength(255),
            TextInput::make('client_secret')
                ->label('hata::payments.paypal.client_secret')
                ->password()
                ->revealable()
                ->required()
                ->maxLength(255),
            // shown after the address for notices is added at PayPal
            TextInput::make('webhook_id')
                ->label('hata::payments.paypal.webhook_id')
                ->helperText('hata::payments.paypal.webhook_id_hint')
                ->maxLength(255),
        ];
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true);
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $order = $this->post('/v2/checkout/orders', [
            'intent' => $attempt->mode === PaymentMode::Hold ? 'AUTHORIZE' : 'CAPTURE',
            'purchase_units' => [[
                'custom_id' => $attempt->reference,
                'description' => mb_substr($attempt->description, 0, self::DESCRIPTION_MAX),
                'amount' => self::money($attempt->amount, $attempt->currency),
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $attempt->returnUrl,
                'cancel_url' => $attempt->returnUrl,
                // no slow payment: it would still be on its way when the order is long past
                'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ], $settings, $attempt->reference);

        $id = self::text($order, 'id');
        $links = is_array($order['links'] ?? null) ? $order['links'] : [];
        $url = array_find($links, fn (mixed $link): bool => in_array($link['rel'] ?? null, ['payer-action', 'approve'], true))['href'] ?? null;

        if ($id === null || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw PaymentFailed::unanswered();
        }

        return new Redirect($url, $id, now()->addHours(self::VALID_HOURS));
    }

    public function complete(PaymentAttempt $attempt, Request $request, array $settings): Notice
    {
        $order = $this->order($attempt, $settings);

        // the query of the return is not believed: PayPal says whether the buyer approved
        if (($order['status'] ?? null) !== 'APPROVED') {
            return $this->read($attempt, $order);
        }

        $action = $attempt->payment->mode === PaymentMode::Hold ? 'authorize' : 'capture';

        try {
            $this->post($this->path($attempt).'/'.$action, null, $settings, $attempt->reference.'-complete');
        } catch (PaymentFailed $failure) {
            if (! in_array($failure->providerCode, ['ORDER_ALREADY_CAPTURED', 'ORDER_ALREADY_AUTHORIZED'], true)) {
                throw $failure;
            }
        }

        // the answer of the call may leave out what `status()` reads
        return $this->status($attempt, $settings);
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        return $this->read($attempt, $this->order($attempt, $settings));
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $body = $request->getContent();
        $event = json_decode($body, true);
        $webhook = self::setting($settings, 'webhook_id');
        $proof = array_map(fn (string $header): string => (string) $request->header($header), self::NOTICE_HEADERS);

        if (! is_array($event) || $webhook === '' || in_array('', $proof, true)) {
            throw PaymentFailed::because('signature');
        }

        // a failure to ask is no refusal of the notice: PayPal is to tell it again
        try {
            // the event goes as the very bytes received: encoded anew, its signature would not match
            $json = substr((string) json_encode([...$proof, 'webhook_id' => $webhook]), 0, -1).',"webhook_event":'.$body.'}';
            $verdict = $this->post('/v1/notifications/verify-webhook-signature', $json, $settings)['verification_status'] ?? null;
        } catch (PaymentFailed) {
            throw PaymentFailed::unanswered();
        }

        if ($verdict !== 'SUCCESS') {
            throw PaymentFailed::because('signature');
        }

        $attempt = is_array($event['resource'] ?? null) ? self::attemptOf($event['resource']) : null;

        if ($attempt === null) {
            return null;
        }

        try {
            return $attempt->external_id === null ? throw PaymentFailed::unanswered() : $this->status($attempt, $settings);
        } catch (PaymentFailed) {
            throw PaymentFailed::unanswered();
        }
    }

    public function acknowledge(Notice $notice, array $settings): Response
    {
        return new Response;
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->post('/v2/payments/authorizations/'.$this->kept($attempt, 'authorization_id').'/capture', [
            'amount' => self::money($amount, $attempt->payment->currency),
            'final_capture' => true,
        ], $settings);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->post('/v2/payments/authorizations/'.$this->kept($attempt, 'authorization_id').'/void', null, $settings);
    }

    public function holdDays(): int
    {
        return self::HOLD_DAYS;
    }

    public function capturesPart(): bool
    {
        return true;
    }

    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->post('/v2/payments/captures/'.$this->kept($attempt, 'capture_id').'/refund', [
            'amount' => self::money($amount, $attempt->payment->currency),
            'custom_id' => $attempt->reference,
        ], $settings, $attempt->reference.'-refund-'.$attempt->refunded_amount.'-'.$amount);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function check(array $settings): void
    {
        Cache::forget(self::tokenKey($settings));
        $this->token($settings);
    }

    // ---- What PayPal says

    /**
     * The order as it stands; empty where PayPal does not know it and no money was in it.
     *
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     */
    private function order(PaymentAttempt $attempt, array $settings): array
    {
        try {
            $response = OutgoingRequest::make()->acceptJson()->withToken($this->token($settings))->get(self::base($settings).$this->path($attempt));
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        if ($response->status() !== 404) {
            return $this->answerOf($response, $settings);
        }

        // of one with money, an order that is not found says nothing: what was asked may well have been done
        return in_array($attempt->state, [AttemptState::Held, AttemptState::Paid], true) ? throw PaymentFailed::unanswered() : [];
    }

    /**
     * @param  array<array-key, mixed>  $order
     */
    private function read(PaymentAttempt $attempt, array $order): Notice
    {
        $unit = is_array($order['purchase_units'][0] ?? null) ? $order['purchase_units'][0] : [];
        $payments = is_array($unit['payments'] ?? null) ? $unit['payments'] : [];
        $captures = self::listOf($payments, 'captures');
        $holds = self::listOf($payments, 'authorizations');

        $taken = array_values(array_filter($captures, fn (array $capture): bool => in_array($capture['status'] ?? null, self::TAKEN, true)));
        $capture = $taken[0]
            ?? array_find($captures, fn (array $capture): bool => ($capture['status'] ?? null) === 'PENDING')
            ?? $captures[array_key_last($captures)] ?? null;
        $hold = $holds[array_key_last($holds)] ?? null;

        [$state, $busy] = match (true) {
            $taken !== [] => [AttemptState::Paid, false],
            ($capture['status'] ?? null) === 'PENDING' => [AttemptState::Pending, true],
            // a declined capture leaves the authorization to be taken again
            in_array($capture['status'] ?? null, ['DECLINED', 'FAILED'], true) => [AttemptState::Failed, false],
            ($hold['status'] ?? null) === 'CREATED' => [AttemptState::Held, false],
            // the last two: money was taken of it, and the capture is not listed yet
            in_array($hold['status'] ?? null, ['PENDING', 'CAPTURED', 'PARTIALLY_CAPTURED'], true) => [AttemptState::Pending, true],
            ($hold['status'] ?? null) === 'DENIED' => [AttemptState::Failed, false],
            ($hold['status'] ?? null) === 'VOIDED' => [AttemptState::Released, false],
            $attempt->state === AttemptState::Cancelled => [AttemptState::Cancelled, false],
            $attempt->expires_at?->isPast() === true => [AttemptState::Expired, false],
            default => [AttemptState::Pending, false],
        };

        $currency = self::text(is_array($unit['amount'] ?? null) ? $unit['amount'] : [], 'currency_code');
        $captured = null;
        $refunded = null;

        if ($state === AttemptState::Paid) {
            $captured = array_sum(array_map(self::sumOf(...), $taken));
            $refunds = self::listOf($payments, 'refunds');
            $done = array_filter($refunds, fn (array $refund): bool => ($refund['status'] ?? null) === 'COMPLETED');
            $refunded = array_sum(array_map(self::sumOf(...), $done)) ?: null;
            $busy = array_any($refunds, fn (array $refund): bool => ($refund['status'] ?? null) === 'PENDING');

            if ($refunds === []) {
                if (($capture['status'] ?? null) === 'REFUNDED') {
                    $refunded = $captured;
                } elseif (($capture['status'] ?? null) === 'PARTIALLY_REFUNDED') {
                    // a part went back and no sum is named: nothing says that an asked refund was not made
                    $busy = $attempt->awaitsRefund();
                }
            }
        }

        return new Notice(
            $attempt->reference,
            null,
            $state,
            is_array($unit['amount'] ?? null) ? self::sumOf($unit) : null,
            $currency,
            captured: $captured,
            refunded: $refunded,
            data: array_filter([
                'authorization_id' => self::text($hold ?? [], 'id'),
                'capture_id' => self::text($taken[0] ?? [], 'id'),
            ]),
            busy: $busy,
        );
    }

    /**
     * The attempt a notice is about: by our reference, else by its order.
     *
     * @param  array<array-key, mixed>  $resource
     */
    private static function attemptOf(array $resource): ?PaymentAttempt
    {
        $unit = is_array($resource['purchase_units'][0] ?? null) ? $resource['purchase_units'][0] : [];
        $reference = self::text($resource, 'custom_id') ?? self::text($unit, 'custom_id');

        if ($reference !== null) {
            return PaymentAttempt::query()->where('reference', $reference)->first();
        }

        $order = $resource['supplementary_data']['related_ids']['order_id'] ?? null;

        return is_string($order) && $order !== '' ? PaymentAttempt::query()->where('external_id', $order)->first() : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<array-key, mixed>>
     */
    private static function listOf(array $data, string $name): array
    {
        return is_array($data[$name] ?? null) ? array_values(array_filter($data[$name], is_array(...))) : [];
    }

    /**
     * The sum of what has an `amount`, in minor units.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function sumOf(array $data): int
    {
        $amount = is_array($data['amount'] ?? null) ? $data['amount'] : [];
        $currency = self::text($amount, 'currency_code');

        return $currency !== null && is_numeric($amount['value'] ?? null) ? Currency::toMinor((float) $amount['value'], $currency) : throw PaymentFailed::unanswered();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $name): ?string
    {
        return is_string($data[$name] ?? null) && $data[$name] !== '' ? $data[$name] : null;
    }

    // ---- What PayPal is told

    /**
     * @return array{currency_code: string, value: string}
     */
    private static function money(int $amount, string $currency): array
    {
        return ['currency_code' => $currency, 'value' => number_format((float) Currency::toMajor($amount, $currency), Currency::decimals($currency), '.', '')];
    }

    private function path(PaymentAttempt $attempt): string
    {
        return '/v2/checkout/orders/'.rawurlencode((string) $attempt->external_id);
    }

    private function kept(PaymentAttempt $attempt, string $name): string
    {
        $id = self::text($attempt->readData(), $name);

        return $id === null ? throw PaymentFailed::because('attempt_unreadable') : rawurlencode($id);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function setting(array $settings, string $name): string
    {
        $value = $settings[$name] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function base(array $settings): string
    {
        return ($settings['test_mode'] ?? false) === true ? self::SANDBOX : self::LIVE;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function tokenKey(array $settings): string
    {
        return 'hata:paypal-token:'.hash('sha256', self::base($settings)."\n".self::setting($settings, 'client_id')."\n".self::setting($settings, 'client_secret'));
    }

    /**
     * The access token of the keys, kept in the cache until shortly before it ends.
     *
     * @param  array<string, mixed>  $settings
     */
    private function token(array $settings): string
    {
        $key = self::tokenKey($settings);
        $kept = Cache::get($key);

        // it can refund, so it is not readable where the cache is kept
        if (is_string($kept)) {
            try {
                return Crypt::decryptString($kept);
            } catch (DecryptException) {
                // the `APP_KEY` has changed: a new one is asked for
            }
        }

        try {
            /** @var ClientResponse $response */
            $response = OutgoingRequest::make()
                ->acceptJson()
                ->withBasicAuth(self::setting($settings, 'client_id'), self::setting($settings, 'client_secret'))
                ->asForm()
                ->post(self::base($settings).'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException) {
            throw PaymentFailed::unanswered();
        }

        $answer = $this->answerOf($response, $settings);
        $token = self::text($answer, 'access_token') ?? throw PaymentFailed::unanswered();
        $seconds = (int) ($answer['expires_in'] ?? 0) - 60;

        if ($seconds > 0) {
            Cache::put($key, Crypt::encryptString($token), $seconds);
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>|string|null  $data  a string is JSON already; null is no body
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function post(string $path, array|string|null $data, array $settings, ?string $requestId = null): array
    {
        $request = OutgoingRequest::make()
            ->acceptJson()
            ->withToken($this->token($settings))
            ->withHeaders($requestId === null ? [] : ['PayPal-Request-Id' => $requestId]);

        // PayPal refuses a call that does not say it is JSON, one with no body too
        $request->withBody(is_string($data) ? $data : ($data === null ? '{}' : (string) json_encode($data)), 'application/json');

        try {
            /** @var ClientResponse $response */
            $response = $request->post(self::base($settings).$path);
        } catch (ConnectionException) {
            throw PaymentFailed::unanswered();
        }

        return $this->answerOf($response, $settings);
    }

    /**
     * A 4xx is a clear no, but for a timeout and a call that is still in progress (409).
     *
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function answerOf(ClientResponse $response, array $settings): array
    {
        if ($response->clientError() && ! in_array($response->status(), [408, 409], true)) {
            if ($response->status() === 401) {
                Cache::forget(self::tokenKey($settings));

                throw new PaymentFailed('hata::payments.errors.keys', '401');
            }

            $code = $response->json('details.0.issue') ?? $response->json('name');

            throw new PaymentFailed('hata::payments.errors.refused', is_string($code) ? $code : (string) $response->status());
        }

        if (! $response->successful()) {
            throw PaymentFailed::unanswered();
        }

        // "void" answers with nothing
        if ($response->status() === 204) {
            return [];
        }

        $answer = $response->json();

        return is_array($answer) ? $answer : throw PaymentFailed::unanswered();
    }
}
