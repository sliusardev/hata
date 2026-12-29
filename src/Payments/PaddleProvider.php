<?php

namespace Hata\Payments;

use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Paddle (https://developer.paddle.com), a merchant of record for digital goods: a transaction per attempt, paid in
 * Paddle's checkout on the payment's own page. The price holds the tax, so the buyer pays the sum they see. A notice only
 * says that something changed, so once it is proven the transaction is asked for. Paddle holds no money for us.
 */
final class PaddleProvider implements CancelsAttempts, ChecksSettings, PaymentProvider, ReceivesNotices, RefundsPayments
{
    private const string LIVE = 'https://api.paddle.com';

    private const string SANDBOX = 'https://sandbox-api.paddle.com';

    private const int VALID_DAYS = 1;

    private const int NOTICE_SECONDS = 300;

    private const int PRICE_NAME_MAX = 150;

    private const int PRODUCT_NAME_MAX = 200;

    private const int DESCRIPTION_MAX = 500;

    private const array CURRENCIES = ['USD', 'EUR', 'GBP', 'JPY', 'AUD', 'CAD', 'CHF', 'HKD', 'SGD', 'SEK', 'ARS', 'BRL', 'CLP', 'CNY', 'COP', 'CZK', 'DKK', 'HUF', 'ILS', 'INR', 'KRW', 'MXN', 'NOK', 'NZD', 'PEN', 'PLN', 'RUB', 'THB', 'TRY', 'TWD', 'UAH', 'VND', 'ZAR'];

    /**
     * Of the checkout; for another the browser's is taken.
     */
    private const array LANGUAGES = ['ar', 'da', 'de', 'en', 'es', 'fr', 'it', 'ja', 'ko', 'nl', 'no', 'pl', 'pt', 'ru', 'sv', 'tr'];

    private const array TAX_CATEGORIES = ['digital-goods', 'saas', 'ebooks', 'software-programming-services', 'website-hosting', 'training-services', 'standard'];

    public static function type(): string
    {
        return 'paddle';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.paddle');
    }

    public function schema(): array
    {
        $categories = [];

        foreach (self::TAX_CATEGORIES as $category) {
            $categories[$category] = 'hata::payments.paddle.categories.'.$category;
        }

        return [
            TextInput::make('api_key')
                ->label('hata::payments.paddle.api_key')
                ->helperText('hata::payments.paddle.api_key_hint')
                ->password()
                ->revealable()
                ->required()
                ->maxLength(255),
            TextInput::make('client_token')
                ->label('hata::payments.paddle.client_token')
                ->helperText('hata::payments.paddle.client_token_hint')
                ->required()
                ->maxLength(255),
            // Paddle gives it only after the address for notices is saved there
            TextInput::make('webhook_secret')
                ->label('hata::payments.paddle.webhook_secret')
                ->helperText('hata::payments.paddle.webhook_secret_hint')
                ->password()
                ->revealable()
                ->maxLength(255),
            Select::make('tax_category')
                ->label('hata::payments.paddle.tax_category')
                ->helperText('hata::payments.paddle.tax_category_hint')
                ->options($categories)
                ->default(self::TAX_CATEGORIES[0])
                ->selectablePlaceholder(false)
                ->required(),
        ];
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true);
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $category = self::setting($settings, 'tax_category');

        $transaction = $this->send('post', '/transactions', [
            'items' => [['quantity' => 1, 'price' => [
                'description' => mb_substr($attempt->description, 0, self::DESCRIPTION_MAX),
                'name' => mb_substr($attempt->description, 0, self::PRICE_NAME_MAX),
                'unit_price' => ['amount' => (string) $attempt->amount, 'currency_code' => $attempt->currency],
                // the tax is inside: the buyer pays the sum they saw
                'tax_mode' => 'internal',
                'quantity' => ['minimum' => 1, 'maximum' => 1],
                'product' => [
                    'name' => mb_substr($attempt->description, 0, self::PRODUCT_NAME_MAX),
                    'tax_category' => $category === '' ? self::TAX_CATEGORIES[0] : $category,
                ],
            ]]],
            'custom_data' => ['reference' => $attempt->reference],
        ], $settings);

        $id = self::text($transaction, 'id') ?? throw PaymentFailed::unanswered();

        return new ProviderView('hata::payments.paddle', [
            'transaction' => $id,
            'token' => self::setting($settings, 'client_token'),
            'sandbox' => self::isTest($settings),
            'locale' => in_array($attempt->locale, self::LANGUAGES, true) ? $attempt->locale : null,
            'returnUrl' => $attempt->returnUrl,
        ], $id, now()->addDays(self::VALID_DAYS));
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        $transaction = $this->send('get', '/transactions/'.rawurlencode((string) $attempt->external_id), [], $settings);
        $status = self::text($transaction, 'status') ?? throw PaymentFailed::unanswered();

        [$state, $busy] = match ($status) {
            'paid', 'completed' => [AttemptState::Paid, false],
            'billed' => [AttemptState::Pending, true],
            'canceled' => [AttemptState::Cancelled, false],
            default => [AttemptState::Pending, false],
        };

        $price = $transaction['items'][0]['price']['unit_price']['amount'] ?? null;
        $total = $transaction['details']['totals']['grand_total'] ?? null;
        $charged = is_numeric($total) ? (int) $total : null;
        // the buyer's browser holds the checkout: with a discount or other goods, what was paid is not what was asked
        $changed = count((array) ($transaction['items'] ?? [])) !== 1
            || (int) ($transaction['items'][0]['quantity'] ?? 0) !== 1
            || (int) ($transaction['details']['totals']['discount'] ?? 0) > 0;
        $amount = ! $changed && is_numeric($price) ? (int) $price : null;
        $captured = $changed ? $charged : $amount;
        $item = $transaction['details']['line_items'][0]['id'] ?? null;
        $refunded = null;

        if ($state === AttemptState::Paid) {
            [$refunded, $busy] = $this->adjustmentsOf($attempt, $settings);

            // all the buyer paid went back, though a tax may have been taken off the price for them
            if ($refunded !== null && $captured !== null) {
                $refunded = $charged > 0 && $refunded >= $charged ? $captured : min($refunded, $captured);
            }
        }

        return new Notice(
            $attempt->reference,
            null,
            $state,
            $amount,
            self::text($transaction, 'currency_code'),
            // the price is what was asked for, whatever Paddle counts inside it
            captured: $state === AttemptState::Paid ? $captured : null,
            refunded: $refunded,
            charged: $charged,
            data: is_string($item) ? ['item_id' => $item] : [],
            busy: $busy,
        );
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $body = $request->getContent();

        if (! self::signed($body, (string) $request->header('Paddle-Signature'), self::setting($settings, 'webhook_secret'))) {
            throw PaymentFailed::because('signature');
        }

        $data = json_decode($body, true)['data'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        $reference = is_array($data['custom_data'] ?? null) ? self::text($data['custom_data'], 'reference') : null;
        $id = self::text($data, 'transaction_id') ?? self::text($data, 'id');
        $attempt = match (true) {
            $reference !== null => PaymentAttempt::query()->where('reference', $reference)->first(),
            $id !== null => PaymentAttempt::query()->where('external_id', $id)->first(),
            default => null,
        };

        if ($attempt === null) {
            return null;
        }

        // the notice of a new transaction may be here before `start()` has stored it
        if ($attempt->external_id === null && $id !== null && str_starts_with($id, 'txn_')) {
            $attempt->external_id = $id;
        }

        // a failure to ask is no refusal of the notice: Paddle is to tell it again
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

    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $whole = $amount === $attempt->captured_amount && $attempt->refunded_amount === 0;
        $item = self::text($attempt->readData(), 'item_id');

        if (! $whole && $item === null) {
            throw PaymentFailed::because('attempt_unreadable');
        }

        $this->send('post', '/adjustments', [
            'action' => 'refund',
            'transaction_id' => (string) $attempt->external_id,
            'reason' => mb_substr($attempt->payment->description, 0, self::DESCRIPTION_MAX),
            ...($whole ? ['type' => 'full'] : [
                'type' => 'partial',
                'tax_mode' => 'internal',
                'items' => [['item_id' => $item, 'type' => 'partial', 'amount' => (string) $amount]],
            ]),
        ], $settings);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function cancel(PaymentAttempt $attempt, array $settings): void
    {
        $this->send('patch', '/transactions/'.rawurlencode((string) $attempt->external_id), ['status' => 'canceled'], $settings);
    }

    public function check(array $settings): void
    {
        $this->send('get', '/event-types', [], $settings);
    }

    // ---- What Paddle says

    /**
     * The money given back of a transaction, by a refund or a chargeback, and whether Paddle still looks at a refund.
     *
     * @param  array<string, mixed>  $settings
     * @return array{int|null, bool}
     */
    private function adjustmentsOf(PaymentAttempt $attempt, array $settings): array
    {
        $adjustments = $this->send('get', '/adjustments', ['transaction_id' => (string) $attempt->external_id, 'per_page' => '50'], $settings);
        $sum = 0;
        $busy = false;

        foreach ($adjustments as $adjustment) {
            if (! is_array($adjustment) || ! in_array($adjustment['action'] ?? null, ['refund', 'chargeback'], true)) {
                continue;
            }

            $status = $adjustment['status'] ?? null;
            $sum += $status === 'approved' ? (int) ($adjustment['totals']['total'] ?? 0) : 0;
            $busy = $busy || $status === 'pending_approval';
        }

        return [$sum > 0 ? $sum : null, $busy];
    }

    private static function signed(string $body, string $header, string $secret): bool
    {
        $moment = null;
        $signatures = [];

        foreach (explode(';', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($name === 'ts') {
                $moment = $value;
            } elseif ($name === 'h1') {
                $signatures[] = $value;
            }
        }

        if ($secret === '' || $moment === null || ! ctype_digit($moment) || abs(now()->getTimestamp() - (int) $moment) > self::NOTICE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $moment.':'.$body, $secret);

        return array_any($signatures, fn (string $signature): bool => hash_equals($expected, $signature));
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $name): ?string
    {
        return is_string($data[$name] ?? null) && $data[$name] !== '' ? $data[$name] : null;
    }

    // ---- What Paddle is told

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
    private static function isTest(array $settings): bool
    {
        return ($settings['test_mode'] ?? false) === true;
    }

    /**
     * Keys name their environment: a test gateway takes no live ones, and a live one no sandbox ones.
     *
     * @param  array<string, mixed>  $settings
     */
    private static function otherEnvironment(array $settings): bool
    {
        [$key, $token] = self::isTest($settings) ? ['_live_', 'live_'] : ['_sdbx_', 'test_'];

        return str_contains(self::setting($settings, 'api_key'), $key) || str_starts_with(self::setting($settings, 'client_token'), $token);
    }

    /**
     * The `data` of the answer. A 4xx is a clear no, but for a timeout and a call that is still in progress (409).
     *
     * @param  'get'|'post'|'patch'  $method
     * @param  array<string, mixed>  $data  the query of a `get`, else the body
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function send(string $method, string $path, array $data, array $settings): array
    {
        if (self::otherEnvironment($settings)) {
            throw PaymentFailed::because('keys');
        }

        $request = OutgoingRequest::make()
            ->acceptJson()
            ->asJson()
            ->withToken(self::setting($settings, 'api_key'))
            ->withHeaders(['Paddle-Version' => '1']);
        $url = (self::isTest($settings) ? self::SANDBOX : self::LIVE).$path;

        try {
            /** @var ClientResponse $response */
            $response = match ($method) {
                'get' => $request->get($url, $data === [] ? null : $data),
                'post' => $request->post($url, $data),
                'patch' => $request->patch($url, $data),
            };
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        if ($response->clientError() && ! in_array($response->status(), [408, 409], true)) {
            $code = $response->json('error.code');
            $reason = in_array($response->status(), [401, 403], true) ? 'keys' : 'refused';

            throw new PaymentFailed('hata::payments.errors.'.$reason, is_string($code) ? $code : (string) $response->status());
        }

        $answer = $response->successful() ? $response->json('data') : null;

        return is_array($answer) ? $answer : throw PaymentFailed::unanswered();
    }
}
