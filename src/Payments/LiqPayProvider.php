<?php

namespace Hata\Payments;

use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * LiqPay (https://www.liqpay.ua/uk/doc): the buyer's browser posts a signed form to the checkout, an order per attempt.
 * Everything goes as base64 of JSON, signed with SHA-1 as LiqPay's own SDKs do; sums are in whole units.
 */
final class LiqPayProvider implements ChecksSettings, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments
{
    private const string CHECKOUT = 'https://www.liqpay.ua/api/3/checkout';

    private const string API = 'https://www.liqpay.ua/api/request';

    private const int VERSION = 3;

    /**
     * How long the same form is given again: LiqPay may refuse an order it has seen.
     */
    private const int FORM_MINUTES = 10;

    private const array CURRENCIES = ['UAH', 'USD', 'EUR'];

    private const array KEY_ERRORS = ['invalid_signature', 'err_signature', 'public_key_not_found'];

    private const string NOT_FOUND = 'payment_not_found';

    public static function type(): string
    {
        return 'liqpay';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.liqpay');
    }

    public function schema(): array
    {
        return [
            TextInput::make('public_key')
                ->label('hata::payments.liqpay.public_key')
                ->helperText('hata::payments.liqpay.public_key_hint')
                ->required()
                ->maxLength(255),
            TextInput::make('private_key')
                ->label('hata::payments.liqpay.private_key')
                ->password()
                ->revealable()
                ->required()
                ->maxLength(255),
        ];
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true);
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $fields = self::pack([
            'version' => self::VERSION,
            'public_key' => self::setting($settings, 'public_key'),
            'action' => $attempt->mode === PaymentMode::Hold ? 'hold' : 'pay',
            'amount' => Currency::toMajor($attempt->amount, $attempt->currency),
            'currency' => $attempt->currency,
            'description' => $attempt->description,
            'order_id' => $attempt->reference,
            'language' => $attempt->locale === 'uk' ? 'uk' : 'en',
            'result_url' => $attempt->returnUrl,
            'server_url' => $attempt->notifyUrl,
            'expired_date' => now()->addDay()->utc()->format('Y-m-d H:i:s'),
            ...array_filter(['sender_email' => $attempt->email]),
        ], $settings);

        // the order can be paid for a day, so it is asked about as long
        return new FormPost(self::CHECKOUT, $fields, expiresAt: now()->addDay(), reuseUntil: now()->addMinutes(self::FORM_MINUTES));
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        $order = $this->call('status', ['order_id' => $attempt->reference], $settings);

        // the buyer never posted the form, or left the page before LiqPay made an order
        if (($order['err_code'] ?? null) === self::NOT_FOUND) {
            return new Notice($attempt->reference, null, $attempt->state === AttemptState::Cancelled ? AttemptState::Cancelled : AttemptState::Pending);
        }

        if (in_array($order['err_code'] ?? null, self::KEY_ERRORS, true)) {
            throw self::refused($order);
        }

        // "error" is also the status of an order that failed: that answer names the order
        if (($order['order_id'] ?? null) !== $attempt->reference) {
            throw self::refused($order);
        }

        return self::read($order, $attempt) ?? new Notice($attempt->reference, null, $attempt->state);
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $data = $request->request->get('data');
        $signature = $request->request->get('signature');

        if (! is_string($data) || ! is_string($signature) || ! hash_equals(self::sign($data, $settings), $signature)) {
            throw PaymentFailed::because('signature');
        }

        $order = json_decode((string) base64_decode($data, true), true);

        if (! is_array($order) || ($order['public_key'] ?? null) !== self::setting($settings, 'public_key')) {
            throw PaymentFailed::because('signature');
        }

        $reference = $order['order_id'] ?? null;

        if (! is_string($reference)) {
            return null;
        }

        $attempt = PaymentAttempt::query()->where('reference', $reference)->first();

        // an order of nobody: `Cashier` refuses it
        return $attempt === null ? new Notice($reference, null, AttemptState::Pending) : self::read($order, $attempt);
    }

    public function acknowledge(Notice $notice, array $settings): Response
    {
        return new Response;
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->order('hold_completion', $attempt, $amount, $settings);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->order('refund', $attempt, $attempt->amount, $settings);
    }

    public function holdDays(): int
    {
        return 7;
    }

    public function capturesPart(): bool
    {
        return true;
    }

    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->order('refund', $attempt, $amount, $settings);
    }

    public function refundsPart(): bool
    {
        // the answer about an order does not say how much went back, so a part given back would look like nothing done
        return false;
    }

    public function check(array $settings): void
    {
        // an order there is not: only wrong keys are a failure
        $answer = $this->call('status', ['order_id' => 'check-'.strtolower((string) Str::ulid())], $settings);

        if (($answer['result'] ?? null) !== 'ok' && ($answer['err_code'] ?? null) !== self::NOT_FOUND) {
            throw self::refused($answer);
        }
    }

    // ---- What LiqPay says

    /**
     * An order as the `status` call and the notices give it; null for a status that is not known.
     *
     * @param  array<array-key, mixed>  $order
     */
    private static function read(array $order, PaymentAttempt $attempt): ?Notice
    {
        $status = is_string($order['status'] ?? null) ? $order['status'] : '';
        $currency = is_string($order['currency'] ?? null) ? $order['currency'] : null;
        $amount = self::sum($order, 'amount', $attempt->payment->currency);
        $refunded = self::sum($order, 'refund_amount', $attempt->payment->currency);
        $captured = null;

        $state = match (true) {
            // with "wait_accept" and "wait_lc" the buyer's money is taken already: they must not pay again
            in_array($status, ['success', 'wait_compensation', 'wait_accept', 'wait_lc'], true) => AttemptState::Paid,
            $status === 'hold_wait' => AttemptState::Held,
            in_array($status, ['failure', 'error'], true) => AttemptState::Failed,
            $status === 'reversed' => $attempt->wasTaken() ? AttemptState::Paid : AttemptState::Released,
            $status === 'wait_reserve' => $attempt->state,
            in_array($status, ['processing', 'wait_secure', 'try_again', 'invoice_wait', 'cash_wait', 'prepared', 'wait_card', 'wait_sender', 'wait_qr'], true),
            str_ends_with($status, '_verify') => AttemptState::Pending,
            default => null,
        };

        if ($state === null) {
            return null;
        }

        if ($status === 'reversed' && $state === AttemptState::Paid) {
            $refunded = $refunded ?: ($attempt->captured_amount ?: $attempt->amount);
            $amount = $attempt->amount;
        }

        // a capture of a part may name the smaller sum as the order's
        if ($status === 'success' && $attempt->state === AttemptState::Held && $amount !== null && $amount < $attempt->amount) {
            [$captured, $amount] = [$amount, null];
        }

        // no answer says that a refund was not taken: until the order shows it, it is open
        $open = $status !== 'reversed' && ($refunded ?? 0) <= $attempt->refunded_amount && $attempt->awaitsRefund();
        $code = $order['err_code'] ?? null;

        return new Notice(
            $attempt->reference,
            null,
            $state,
            $amount,
            $currency,
            captured: $captured,
            refunded: $state === AttemptState::Paid && $status !== 'wait_reserve' ? $refunded : null,
            code: is_string($code) && $code !== '' ? $code : null,
            busy: $open || in_array($status, ['processing', 'wait_secure', 'wait_reserve'], true),
        );
    }

    /**
     * A sum in minor units, however it is written.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function sum(array $data, string $name, string $currency): ?int
    {
        $value = $data[$name] ?? null;

        return is_numeric($value) ? Currency::toMinor((float) $value, $currency) : null;
    }

    /**
     * @param  array<array-key, mixed>  $answer
     */
    private static function refused(array $answer): PaymentFailed
    {
        $code = $answer['err_code'] ?? null;

        // without a code nothing is known of what was done
        return is_string($code) && $code !== ''
            ? new PaymentFailed('hata::payments.errors.'.(in_array($code, self::KEY_ERRORS, true) ? 'keys' : 'refused'), $code)
            : PaymentFailed::unanswered();
    }

    // ---- What LiqPay is told

    /**
     * An operation on an order: a capture, or money given back.
     *
     * @param  array<string, mixed>  $settings
     */
    private function order(string $action, PaymentAttempt $attempt, int $amount, array $settings): void
    {
        $answer = $this->call($action, ['order_id' => $attempt->reference, 'amount' => Currency::toMajor($amount, $attempt->payment->currency)], $settings);

        if (($answer['result'] ?? null) !== 'ok') {
            throw self::refused($answer);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function call(string $action, array $data, array $settings): array
    {
        $fields = self::pack(['version' => self::VERSION, 'public_key' => self::setting($settings, 'public_key'), 'action' => $action, ...$data], $settings);

        try {
            $response = OutgoingRequest::make()->acceptJson()->asForm()->post(self::API, $fields);
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        $answer = $response->successful() ? $response->json() : null;

        // a refusal comes as a 200 with a code of its own
        return is_array($answer) ? $answer : throw PaymentFailed::unanswered();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @return array{data: string, signature: string}
     */
    private static function pack(array $data, array $settings): array
    {
        $encoded = base64_encode((string) json_encode($data, JSON_THROW_ON_ERROR));

        return ['data' => $encoded, 'signature' => self::sign($encoded, $settings)];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function sign(string $data, array $settings): string
    {
        $key = self::setting($settings, 'private_key');

        return base64_encode(sha1($key.$data.$key, true));
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function setting(array $settings, string $name): string
    {
        $value = $settings[$name] ?? null;

        return is_string($value) ? $value : '';
    }
}
