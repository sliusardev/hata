<?php

namespace Hata\Payments;

use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stripe (https://docs.stripe.com): a Checkout session per attempt, paid at Stripe's own page. Sums are sent in minor
 * units; a notice only says that something changed, so once it is proven the session is asked for.
 */
final class StripeProvider implements CancelsAttempts, ChecksSettings, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments
{
    private const string API = 'https://api.stripe.com/v1/';

    private const string VERSION = '2026-12-16.endive';

    private const int VALID_HOURS = 23;

    private const int HOLD_DAYS = 7;

    private const int NOTICE_SECONDS = 300;

    private const int NAME_MAX = 250;

    /**
     * Those whose decimals Stripe counts as ISO 4217 does.
     */
    private const array CURRENCIES = ['UAH', 'USD', 'EUR', 'GBP', 'PLN', 'CZK', 'CHF', 'SEK', 'NOK', 'DKK', 'CAD', 'AUD', 'NZD', 'JPY', 'SGD', 'HKD', 'HUF', 'RON'];

    private const array LANGUAGES = ['bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fil', 'fr', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nb', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh'];

    public static function type(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.stripe');
    }

    public function schema(): array
    {
        return [
            TextInput::make('secret_key')
                ->label('hata::payments.stripe.secret_key')
                ->helperText('hata::payments.stripe.secret_key_hint')
                ->password()
                ->revealable()
                ->required()
                ->maxLength(255),
            // Stripe gives it only after the address for notices is saved there
            TextInput::make('webhook_secret')
                ->label('hata::payments.stripe.webhook_secret')
                ->helperText('hata::payments.stripe.webhook_secret_hint')
                ->password()
                ->revealable()
                ->maxLength(255),
        ];
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true);
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $expiresAt = now()->addHours(self::VALID_HOURS);
        $reference = ['reference' => $attempt->reference];

        $session = $this->post('checkout/sessions', [
            'mode' => 'payment',
            // cards, with Apple Pay and Google Pay: a slow way of paying would outlive the session, and be paid twice
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($attempt->currency),
                    'unit_amount' => $attempt->amount,
                    'product_data' => ['name' => mb_substr($attempt->description, 0, self::NAME_MAX)],
                ],
                'quantity' => 1,
            ]],
            'success_url' => $attempt->returnUrl,
            'cancel_url' => $attempt->returnUrl,
            'client_reference_id' => $attempt->reference,
            'metadata' => $reference,
            'payment_intent_data' => [
                'metadata' => $reference,
                ...($attempt->mode === PaymentMode::Hold ? ['capture_method' => 'manual'] : []),
            ],
            ...array_filter(['customer_email' => $attempt->email]),
            'locale' => in_array($attempt->locale, self::LANGUAGES, true) ? $attempt->locale : 'auto',
            'expires_at' => $expiresAt->getTimestamp(),
        ], $settings, ['Idempotency-Key' => $attempt->reference]);

        $id = self::text($session, 'id');
        $url = self::text($session, 'url');

        if ($id === null || ! str_starts_with((string) $url, 'https://')) {
            throw PaymentFailed::unanswered();
        }

        return new Redirect((string) $url, $id, $expiresAt);
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        $session = $this->get('checkout/sessions/'.rawurlencode((string) $attempt->external_id), ['expand' => ['payment_intent.latest_charge']], $settings);

        if (! is_string($session['status'] ?? null)) {
            throw PaymentFailed::unanswered();
        }

        $intent = is_array($session['payment_intent'] ?? null) ? $session['payment_intent'] : [];
        $id = self::text($intent, 'id');
        $status = $intent['status'] ?? null;

        [$state, $busy] = match (true) {
            $status === 'requires_capture' => [AttemptState::Held, false],
            $status === 'succeeded' => [AttemptState::Paid, false],
            $status === 'processing' => [AttemptState::Pending, true],
            $status === 'canceled' && $attempt->state === AttemptState::Held => [AttemptState::Released, false],
            $session['status'] === 'expired' => [AttemptState::Expired, false],
            // a slow way of paying: the money is on its way, or not coming
            $session['status'] === 'complete' && ($session['payment_status'] ?? null) === 'unpaid' => [AttemptState::Pending, true],
            default => [AttemptState::Pending, false],
        };

        $refunded = null;
        $charge = is_array($intent['latest_charge'] ?? null) ? $intent['latest_charge'] : [];

        // one asked for here may not be counted on the charge yet
        if ($state === AttemptState::Paid && $id !== null && (($charge['amount_refunded'] ?? 0) > 0 || $attempt->awaitsRefund())) {
            [$refunded, $busy] = $this->refundsOf($id, $settings);
        }

        return new Notice(
            $attempt->reference,
            null,
            $state,
            self::sum($session, 'amount_total'),
            is_string($session['currency'] ?? null) ? strtoupper($session['currency']) : null,
            captured: $state === AttemptState::Paid ? self::sum($intent, 'amount_received') : null,
            refunded: $refunded,
            data: $id === null ? [] : ['payment_intent' => $id],
            busy: $busy,
        );
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $body = $request->getContent();

        if (! self::signed($body, (string) $request->header('Stripe-Signature'), self::setting($settings, 'webhook_secret'))) {
            throw PaymentFailed::because('signature');
        }

        $object = json_decode($body, true)['data']['object'] ?? null;

        if (! is_array($object)) {
            return null;
        }

        // a failure to ask is no refusal of the notice: Stripe is to tell it again
        try {
            $attempt = $this->attemptOf($object, $settings);

            if ($attempt === null) {
                return null;
            }

            // the notice may be here before `start()` has stored the session
            $id = self::text($object, 'id');

            if ($attempt->external_id === null && $id !== null && str_starts_with($id, 'cs_')) {
                $attempt->external_id = $id;
            }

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
        $this->post('payment_intents/'.$this->intentOf($attempt).'/capture', ['amount_to_capture' => $amount], $settings);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->post('payment_intents/'.$this->intentOf($attempt).'/cancel', [], $settings);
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
        $this->post('refunds', ['payment_intent' => $this->intentOf($attempt), 'amount' => $amount], $settings);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function cancel(PaymentAttempt $attempt, array $settings): void
    {
        $this->post('checkout/sessions/'.rawurlencode((string) $attempt->external_id).'/expire', [], $settings);
    }

    public function check(array $settings): void
    {
        try {
            $response = $this->request($settings)->get(self::API.'balance');
        } catch (ConnectionException) {
            throw PaymentFailed::unanswered();
        }

        // a restricted key may not read the balance, and still take money
        if ($response->status() !== 403) {
            self::read($response);
        }
    }

    // ---- What Stripe says

    /**
     * The money given back for an intent, and whether Stripe still works on a refund of it.
     *
     * @param  array<string, mixed>  $settings
     * @return array{int, bool}
     */
    private function refundsOf(string $intent, array $settings): array
    {
        $refunds = $this->get('refunds', ['payment_intent' => $intent, 'limit' => 100], $settings)['data'] ?? null;

        if (! is_array($refunds)) {
            throw PaymentFailed::unanswered();
        }

        $sum = 0;
        $busy = false;

        foreach ($refunds as $refund) {
            $status = $refund['status'] ?? null;
            $sum += $status === 'succeeded' ? (int) ($refund['amount'] ?? 0) : 0;
            $busy = $busy || in_array($status, ['pending', 'requires_action'], true);
        }

        return [$sum, $busy];
    }

    /**
     * The attempt a notice is about: by our reference, else by the session of its payment intent.
     *
     * @param  array<array-key, mixed>  $object
     * @param  array<string, mixed>  $settings
     */
    private function attemptOf(array $object, array $settings): ?PaymentAttempt
    {
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
        $reference = self::text($metadata, 'reference') ?? self::text($object, 'client_reference_id');

        if ($reference !== null) {
            return PaymentAttempt::query()->where('reference', $reference)->first();
        }

        $intent = self::text($object, 'payment_intent');

        if ($intent === null) {
            return null;
        }

        $id = $this->get('checkout/sessions', ['payment_intent' => $intent], $settings)['data'][0]['id'] ?? null;

        return is_string($id) ? PaymentAttempt::query()->where('external_id', $id)->first() : null;
    }

    private static function signed(string $body, string $header, string $secret): bool
    {
        $moment = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($name === 't') {
                $moment = $value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($secret === '' || $moment === null || ! ctype_digit($moment) || abs(now()->getTimestamp() - (int) $moment) > self::NOTICE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $moment.'.'.$body, $secret);

        return array_any($signatures, fn (string $signature): bool => hash_equals($expected, $signature));
    }

    private function intentOf(PaymentAttempt $attempt): string
    {
        $intent = self::text($attempt->readData(), 'payment_intent');

        return $intent === null ? throw PaymentFailed::because('attempt_unreadable') : rawurlencode($intent);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $name): ?string
    {
        return is_string($data[$name] ?? null) && $data[$name] !== '' ? $data[$name] : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function sum(array $data, string $name): ?int
    {
        return is_numeric($data[$name] ?? null) ? (int) $data[$name] : null;
    }

    // ---- What Stripe is told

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
    private function request(array $settings): PendingRequest
    {
        // a test key on a live gateway would take test cards for money
        $mode = ($settings['test_mode'] ?? false) === true ? '_live_' : '_test_';

        if (preg_match('/\A[sr]k'.$mode.'/', self::setting($settings, 'secret_key')) === 1) {
            throw PaymentFailed::because('keys');
        }

        return OutgoingRequest::make()
            ->acceptJson()
            ->withBasicAuth(self::setting($settings, 'secret_key'), '')
            ->withHeaders(['Stripe-Version' => self::VERSION]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function get(string $path, array $query, array $settings): array
    {
        try {
            $response = $this->request($settings)->get(self::API.$path, $query);
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        return self::read($response);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $headers
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function post(string $path, array $data, array $settings, array $headers = []): array
    {
        try {
            /** @var ClientResponse $response */
            $response = $this->request($settings)->withHeaders($headers)->asForm()->post(self::API.$path, $data);
        } catch (ConnectionException) {
            throw PaymentFailed::unanswered();
        }

        return self::read($response);
    }

    /**
     * A 4xx is a clear no, but for a timeout and a call that is still in progress (409).
     *
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private static function read(ClientResponse $response): array
    {
        $answer = $response->json();

        if ($response->clientError() && ! in_array($response->status(), [408, 409], true)) {
            $code = $response->json('error.code');
            $code = is_string($code) ? $code : (string) $response->status();

            throw new PaymentFailed('hata::payments.errors.'.($response->status() === 401 ? 'keys' : 'refused'), $code);
        }

        return $response->successful() && is_array($answer) ? $answer : throw PaymentFailed::unanswered();
    }
}
