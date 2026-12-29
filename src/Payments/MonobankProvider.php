<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;
use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * monobank's internet acquiring (https://monobank.ua/api-docs/acquiring): an invoice per attempt, paid at monobank's own
 * page. Hryvnia alone; sums are in kopecks, as Hata's.
 */
final class MonobankProvider implements CancelsAttempts, ChecksSettings, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments, TakesReceiptLines
{
    private const string API = 'https://api.monobank.ua/api/merchant/';

    private const int HRYVNIA = 980;

    private const int VALID_SECONDS = 86400;

    /**
     * The public key is asked for again when a signature does not fit it, but not for every forged one.
     */
    private const int KEY_FETCH_SECONDS = 60;

    private const int KEY_DAYS = 30;

    public static function type(): string
    {
        return 'monobank';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.monobank');
    }

    public function schema(): array
    {
        return [
            TextInput::make('token')
                ->label('hata::payments.monobank.token')
                ->helperText('hata::payments.monobank.token_hint')
                ->password()
                ->revealable()
                ->required()
                ->maxLength(255),
        ];
    }

    public function supports(string $currency): bool
    {
        return $currency === 'UAH';
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $expires = now()->addSeconds(self::VALID_SECONDS);
        $order = ['reference' => $attempt->reference, 'destination' => $attempt->description];

        if ($attempt->lines !== []) {
            $order['basketOrder'] = array_map(fn (PaymentLine $line): array => self::item($line, withTotal: true), $attempt->lines);
        }

        $invoice = $this->call('post', 'invoice/create', [
            'amount' => $attempt->amount,
            'ccy' => self::HRYVNIA,
            'paymentType' => $attempt->mode === PaymentMode::Hold ? 'hold' : 'debit',
            'redirectUrl' => $attempt->returnUrl,
            'webHookUrl' => $attempt->notifyUrl,
            'validity' => self::VALID_SECONDS,
            'merchantPaymInfo' => $order,
        ], $settings);

        $id = $invoice['invoiceId'] ?? null;
        $url = $invoice['pageUrl'] ?? null;

        if (! is_string($id) || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw PaymentFailed::unanswered();
        }

        return new Redirect($url, $id, $expires);
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        try {
            $invoice = $this->call('get', 'invoice/status', ['invoiceId' => self::invoiceOf($attempt)], $settings);
        } catch (PaymentFailed $failure) {
            if ($failure->providerCode === 'NOT_FOUND' && $attempt->state === AttemptState::Cancelled) {
                // withdrawn, and forgotten there: no money can come of it
                return new Notice($attempt->reference, null, AttemptState::Cancelled);
            }

            throw $failure;
        }

        return self::read($invoice, $attempt) ?? throw PaymentFailed::unanswered();
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $body = $request->getContent();
        $this->prove($body, (string) $request->headers->get('X-Sign'), $settings);
        $invoice = json_decode($body, true);

        return is_array($invoice) ? self::read($invoice) : null;
    }

    public function acknowledge(Notice $notice, array $settings): Response
    {
        return new Response;
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $data = ['invoiceId' => self::invoiceOf($attempt), 'amount' => $amount];

        // it has the goods of the whole sum from the start
        if ($lines !== [] && $amount !== $attempt->amount) {
            $data['items'] = array_map(self::item(...), $lines);
        }

        $this->call('post', 'invoice/finalize', $data, $settings);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->giveBack(['invoiceId' => self::invoiceOf($attempt)], $settings);
    }

    public function holdDays(): int
    {
        return 9;
    }

    public function capturesPart(): bool
    {
        return true;
    }

    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $data = ['invoiceId' => self::invoiceOf($attempt)];

        if ($amount !== $attempt->captured_amount) {
            $data['amount'] = $amount;
        }

        if ($lines !== []) {
            $data['items'] = array_map(self::item(...), $lines);
        }

        $this->giveBack($data, $settings);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function cancel(PaymentAttempt $attempt, array $settings): void
    {
        $this->call('post', 'invoice/remove', ['invoiceId' => self::invoiceOf($attempt)], $settings);
    }

    public function check(array $settings): void
    {
        $this->call('get', 'details', [], $settings);
    }

    // ---- What monobank says

    /**
     * An invoice as `invoice/status` and the notices give it; null for a message that is none.
     *
     * @param  array<array-key, mixed>  $invoice
     */
    private static function read(array $invoice, ?PaymentAttempt $attempt = null): ?Notice
    {
        $status = $invoice['status'] ?? null;
        $reference = self::text($invoice, 'reference');
        $returned = self::returned($invoice);
        $amount = self::sum($invoice, 'amount');
        $captured = null;

        if ($status === 'success') {
            // the final sum is what is left after refunds
            $final = self::sum($invoice, 'finalAmount');
            $captured = $final === null ? $amount : $final + $returned;
        }

        if ($status === 'reversed' || $status === 'expired') {
            $attempt ??= $reference === null ? null : PaymentAttempt::query()->where('reference', $reference)->first();
        }

        $state = match ($status) {
            'created', 'processing' => AttemptState::Pending,
            'hold' => AttemptState::Held,
            'success' => AttemptState::Paid,
            'failure' => AttemptState::Failed,
            // also said of a hold nobody took in time
            'expired' => $attempt?->state === AttemptState::Held ? AttemptState::Released : AttemptState::Expired,
            'reversed' => self::wasTaken($attempt) ? AttemptState::Paid : AttemptState::Released,
            default => null,
        };

        if ($state === null) {
            return null;
        }

        if ($status === 'reversed' && $state === AttemptState::Paid && $returned === 0) {
            // all of it went back, though the list does not say how much
            $returned = max($attempt->captured_amount ?? 0, 0) ?: $amount;
        }

        return new Notice(
            $reference,
            self::text($invoice, 'invoiceId'),
            $state,
            $amount,
            self::currency($invoice),
            captured: $captured,
            refunded: $state === AttemptState::Paid ? $returned : null,
            code: self::text($invoice, 'errCode'),
            at: self::moment($invoice),
            busy: $status === 'processing' || array_any(self::cancellations($invoice), fn (array $entry): bool => ($entry['status'] ?? null) === 'processing'),
        );
    }

    /**
     * Whether money of a reversed invoice was taken before: a charge takes it at once, a hold only when captured.
     */
    private static function wasTaken(?PaymentAttempt $attempt): bool
    {
        return $attempt !== null && ($attempt->state === AttemptState::Paid || $attempt->payment->mode === PaymentMode::Charge);
    }

    /**
     * @param  array<array-key, mixed>  $invoice
     */
    private static function returned(array $invoice): int
    {
        $done = array_filter(self::cancellations($invoice), fn (array $entry): bool => ($entry['status'] ?? null) === 'success');

        return array_sum(array_map(fn (array $entry): int => self::sum($entry, 'amount') ?? 0, $done));
    }

    /**
     * @param  array<array-key, mixed>  $invoice
     * @return list<array<array-key, mixed>>
     */
    private static function cancellations(array $invoice): array
    {
        $list = $invoice['cancelList'] ?? null;

        return is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
    }

    /**
     * @param  array<array-key, mixed>  $invoice
     */
    private static function currency(array $invoice): ?string
    {
        $code = self::sum($invoice, 'ccy');

        // another is told by its number: it is flagged, and a person reads it
        return $code === self::HRYVNIA ? 'UAH' : ($code === null ? null : (string) $code);
    }

    /**
     * @param  array<array-key, mixed>  $invoice
     */
    private static function moment(array $invoice): ?CarbonInterface
    {
        $text = self::text($invoice, 'modifiedDate');

        return $text === null ? null : rescue(fn () => Carbon::parse($text), null, false);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function text(array $data, string $name): ?string
    {
        $value = $data[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function sum(array $data, string $name): ?int
    {
        $value = $data[$name] ?? null;

        return is_int($value) ? $value : null;
    }

    // ---- What monobank is told

    private static function invoiceOf(PaymentAttempt $attempt): string
    {
        return $attempt->external_id ?? throw PaymentFailed::because('unknown_attempt');
    }

    /**
     * A line of a receipt. monobank counts the price times the quantity, so where a discount makes the sum of the line
     * no multiple of its quantity, the line is one piece, with the quantity in its name.
     *
     * @return array<string, mixed>
     */
    private static function item(PaymentLine $line, bool $withTotal = false): array
    {
        $whole = $line->quantity > 0 && $line->total % $line->quantity === 0;

        return [
            'name' => $whole ? $line->name : "{$line->name} × {$line->quantity}",
            'qty' => $whole ? $line->quantity : 1,
            'sum' => $whole ? intdiv($line->total, $line->quantity) : $line->total,
            ...($withTotal ? ['total' => $line->total] : []),
            // required: goods with no code of their own get one of their name, always the same
            'code' => $line->sku ?? substr(hash('sha256', $line->name), 0, 32),
            ...($line->tax !== null && ctype_digit($line->tax) ? ['tax' => [(int) $line->tax]] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     */
    private function giveBack(array $data, array $settings): void
    {
        // "processing" is no answer yet: what came of it is read from the list of cancellations
        if (($this->call('post', 'invoice/cancel', $data, $settings)['status'] ?? null) === 'failure') {
            throw PaymentFailed::because('refused');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function call(string $method, string $path, array $data, array $settings): array
    {
        try {
            $response = OutgoingRequest::make()
                ->withHeader('X-Token', self::token($settings))
                ->acceptJson()
                ->{$method}(self::API.$path, $data);
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        if ($response->successful()) {
            $answer = $response->json();

            return is_array($answer) ? $answer : [];
        }

        if (! $response->clientError() || $response->status() === 408) {
            // it may have been done all the same
            throw PaymentFailed::unanswered();
        }

        $code = $response->json('errCode');

        throw new PaymentFailed(
            'hata::payments.errors.'.($response->status() === 403 ? 'keys' : 'refused'),
            is_string($code) ? $code : (string) $response->status(),
        );
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function token(array $settings): string
    {
        $token = $settings['token'] ?? null;

        return is_string($token) ? $token : '';
    }

    // ---- The signature

    /**
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed when the message is not signed with monobank's key
     */
    private function prove(string $body, string $signature, array $settings): void
    {
        $sign = base64_decode($signature, true);

        if ($sign === false || $sign === '') {
            throw PaymentFailed::because('signature');
        }

        // the key belongs to the token
        $name = 'hata:payments-monobank-key:'.hash('sha256', self::token($settings));
        $key = Cache::get($name);

        if (is_string($key) && self::signed($body, $sign, $key)) {
            return;
        }

        if (! Cache::add($name.':asked', true, self::KEY_FETCH_SECONDS)) {
            // without a key nothing is known of the signature: it is to be sent again
            throw is_string($key) ? PaymentFailed::because('signature') : PaymentFailed::unanswered();
        }

        try {
            $fresh = $this->call('get', 'pubkey', [], $settings)['key'] ?? null;
        } catch (PaymentFailed) {
            throw PaymentFailed::unanswered();
        }

        if (! is_string($fresh)) {
            throw PaymentFailed::unanswered();
        }

        Cache::put($name, $fresh, now()->addDays(self::KEY_DAYS));

        if (! self::signed($body, $sign, $fresh)) {
            throw PaymentFailed::because('signature');
        }
    }

    private static function signed(string $body, string $signature, string $key): bool
    {
        $public = openssl_pkey_get_public((string) base64_decode($key, true));

        return $public !== false && openssl_verify($body, $signature, $public, OPENSSL_ALGO_SHA256) === 1;
    }
}
