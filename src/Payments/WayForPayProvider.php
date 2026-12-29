<?php

namespace Hata\Payments;

use Hata\Channels\OutgoingRequest;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * WayForPay (https://wiki.wayforpay.com): an order per attempt, paid at WayForPay's own page. Hryvnia alone; sums go as
 * `100.00`, and everything is signed with HMAC-MD5 of the values joined by `;`.
 */
final class WayForPayProvider implements ChecksSettings, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments
{
    private const string PAY = 'https://secure.wayforpay.com/pay?behavior=offline';

    private const string API = 'https://api.wayforpay.com/api';

    private const int VALID_SECONDS = 86400;

    private const int HOLD_DAYS = 20;

    private const int DONE = 1100;

    private const int BAD_SIGNATURE = 1113;

    private const int NOT_FOUND = 1127;

    private const int IN_PROCESS = 1131;

    private const array LANGUAGES = ['uk' => 'UA', 'en' => 'EN', 'pl' => 'PL', 'ru' => 'RU'];

    public static function type(): string
    {
        return 'wayforpay';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.wayforpay');
    }

    public function schema(): array
    {
        return [
            TextInput::make('merchant_account')
                ->label('hata::payments.wayforpay.merchant_account')
                ->helperText('hata::payments.wayforpay.merchant_account_hint')
                ->required()
                ->maxLength(255),
            TextInput::make('secret_key')
                ->label('hata::payments.wayforpay.secret_key')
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
        $account = self::setting($settings, 'merchant_account');
        $domain = (string) parse_url($attempt->returnUrl, PHP_URL_HOST);
        $moment = now()->getTimestamp();
        $amount = self::money($attempt->amount);
        $signed = [$account, $domain, $attempt->reference, $moment, $amount, $attempt->currency, $attempt->description, 1, $amount];

        $order = [
            'merchantAccount' => $account,
            'merchantDomainName' => $domain,
            'merchantTransactionSecureType' => 'AUTO',
            'merchantTransactionType' => $attempt->mode === PaymentMode::Hold ? 'AUTH' : 'SALE',
            'merchantSignature' => self::sign($signed, $settings),
            'apiVersion' => 1,
            'orderReference' => $attempt->reference,
            'orderDate' => $moment,
            'amount' => $amount,
            'currency' => $attempt->currency,
            'productName' => [$attempt->description],
            'productCount' => [1],
            'productPrice' => [$amount],
            'returnUrl' => $attempt->returnUrl,
            'serviceUrl' => $attempt->notifyUrl,
            'language' => self::LANGUAGES[$attempt->locale] ?? 'AUTO',
            'orderLifetime' => self::VALID_SECONDS,
            ...($attempt->mode === PaymentMode::Hold ? ['holdTimeout' => self::HOLD_DAYS * self::VALID_SECONDS] : []),
            ...array_filter(['clientEmail' => $attempt->email, 'clientPhone' => $attempt->phone]),
        ];

        $url = $this->send(self::PAY, $order, form: true)['url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw PaymentFailed::unanswered();
        }

        return new Redirect($url, expiresAt: now()->addSeconds(self::VALID_SECONDS));
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        $order = $this->call('CHECK_STATUS', $attempt->reference, [], $settings);

        // an order it does not know is answered as "Declined": nothing was declined
        if (self::code($order) === self::NOT_FOUND) {
            return new Notice($attempt->reference, null, $attempt->state === AttemptState::Cancelled ? AttemptState::Cancelled : AttemptState::Pending);
        }

        if (! is_string($order['transactionStatus'] ?? null) || $order['transactionStatus'] === '') {
            throw self::refused($order);
        }

        return self::read($order, $attempt) ?? new Notice($attempt->reference, null, $attempt->state);
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $order = json_decode($request->getContent(), true);
        $signature = is_array($order) ? ($order['merchantSignature'] ?? null) : null;

        if (! is_array($order) || ! is_string($signature)
            || ($order['merchantAccount'] ?? null) !== self::setting($settings, 'merchant_account')
            || ! hash_equals(self::sign(self::fields($order, 'merchantAccount', 'orderReference', 'amount', 'currency', 'authCode', 'cardPan', 'transactionStatus', 'reasonCode'), $settings), $signature)) {
            throw PaymentFailed::because('signature');
        }

        $reference = $order['orderReference'] ?? null;
        $attempt = is_string($reference) ? PaymentAttempt::query()->where('reference', $reference)->first() : null;

        if ($attempt === null) {
            // an order of nobody: `Cashier` refuses it
            return is_string($reference) ? new Notice($reference, null, AttemptState::Pending) : null;
        }

        // money went back, and the message does not say how much of it is gone in all
        if (in_array($order['transactionStatus'] ?? null, ['Refunded', 'Voided'], true) && $attempt->wasTaken() && ! isset($order['refundAmount'])) {
            try {
                return $this->status($attempt, $settings);
            } catch (PaymentFailed) {
                throw PaymentFailed::unanswered();
            }
        }

        return self::read($order, $attempt);
    }

    public function acknowledge(Notice $notice, array $settings): Response
    {
        $answer = ['orderReference' => (string) $notice->reference, 'status' => 'accept', 'time' => now()->getTimestamp()];

        return new JsonResponse([...$answer, 'signature' => self::sign(array_values($answer), $settings)]);
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $answer = $this->callAbout('SETTLE', $attempt, $amount, [], $settings);

        if (self::code($answer) !== self::DONE) {
            throw self::refused($answer);
        }
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->giveBack($attempt, $attempt->amount, $settings);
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
        $this->giveBack($attempt, $amount, $settings);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function check(array $settings): void
    {
        // an order there is not: only wrong keys are a failure
        $answer = $this->call('CHECK_STATUS', 'check-'.strtolower((string) Str::ulid()), [], $settings);

        if (! in_array(self::code($answer), [self::DONE, self::NOT_FOUND], true)) {
            throw self::refused($answer);
        }
    }

    // ---- What WayForPay says

    /**
     * An order as `CHECK_STATUS` and the notices give it; null for a status that is not known.
     *
     * @param  array<array-key, mixed>  $order
     */
    private static function read(array $order, PaymentAttempt $attempt): ?Notice
    {
        $status = $order['transactionStatus'] ?? null;
        $amount = self::sum($order, 'amount');
        $refunded = self::sum($order, 'refundAmount');
        $back = in_array($status, ['Refunded', 'Voided'], true);
        $captured = null;

        $state = match (true) {
            $status === 'inProcessing', $status === 'InProcessing', $status === 'Pending' => AttemptState::Pending,
            $status === 'WaitingAuthComplete' => AttemptState::Held,
            $status === 'Approved' => AttemptState::Paid,
            $status === 'Expired' => $attempt->state === AttemptState::Held ? AttemptState::Released : AttemptState::Expired,
            $status === 'Declined' => AttemptState::Failed,
            $back => $attempt->wasTaken() ? AttemptState::Paid : AttemptState::Released,
            $status === 'RefundInProcessing' => $attempt->state,
            default => null,
        };

        if ($state === null) {
            return null;
        }

        if ($back && $state === AttemptState::Paid) {
            $refunded = $refunded ?: ($attempt->captured_amount ?: $attempt->amount);
            // the sum of this message may be the one that went back
            $amount = $attempt->amount;
        }

        // a capture of a part may name the smaller sum as the order's
        if ($status === 'Approved' && $attempt->state === AttemptState::Held && $amount !== null && $amount < $attempt->amount) {
            [$captured, $amount] = [$amount, null];
        }

        $code = self::code($order);

        return new Notice(
            $attempt->reference,
            null,
            $state,
            $amount,
            is_string($order['currency'] ?? null) ? $order['currency'] : null,
            captured: $captured,
            refunded: $state === AttemptState::Paid ? $refunded : null,
            code: $code === null || $code === self::DONE ? null : (string) $code,
            busy: in_array($status, ['inProcessing', 'InProcessing', 'Pending', 'RefundInProcessing'], true),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private static function fields(array $data, string ...$names): array
    {
        return array_values(array_map(fn (string $name): string => is_scalar($data[$name] ?? null) ? (string) $data[$name] : '', $names));
    }

    /**
     * A sum in kopecks, however it is written.
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function sum(array $data, string $name): ?int
    {
        $value = $data[$name] ?? null;

        return is_numeric($value) ? Currency::toMinor((float) $value, 'UAH') : null;
    }

    /**
     * @param  array<array-key, mixed>  $answer
     */
    private static function code(array $answer): ?int
    {
        return is_numeric($answer['reasonCode'] ?? null) ? (int) $answer['reasonCode'] : null;
    }

    /**
     * @param  array<array-key, mixed>  $answer
     */
    private static function refused(array $answer): PaymentFailed
    {
        $code = self::code($answer);

        return match ($code) {
            // it may have been done all the same
            null, self::IN_PROCESS => PaymentFailed::unanswered(),
            default => new PaymentFailed('hata::payments.errors.'.($code === self::BAD_SIGNATURE ? 'keys' : 'refused'), (string) $code),
        };
    }

    // ---- What WayForPay is told

    private static function money(int $amount): string
    {
        return number_format((float) Currency::toMajor($amount, 'UAH'), 2, '.', '');
    }

    /**
     * @param  list<string|int>  $values
     * @param  array<string, mixed>  $settings
     */
    private static function sign(array $values, array $settings): string
    {
        return hash_hmac('md5', implode(';', $values), self::setting($settings, 'secret_key'));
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
    private function giveBack(PaymentAttempt $attempt, int $amount, array $settings): void
    {
        $answer = $this->callAbout('REFUND', $attempt, $amount, ['comment' => $attempt->payment->description], $settings);

        if (! in_array($answer['transactionStatus'] ?? null, ['Refunded', 'Voided', 'RefundInProcessing'], true)) {
            throw self::refused($answer);
        }
    }

    /**
     * A call about a sum of an order: it is signed with the sum and the currency too.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     */
    private function callAbout(string $type, PaymentAttempt $attempt, int $amount, array $data, array $settings): array
    {
        return $this->call($type, $attempt->reference, ['amount' => self::money($amount), 'currency' => $attempt->payment->currency, ...$data], $settings);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $settings
     * @return array<array-key, mixed>
     */
    private function call(string $type, string $reference, array $data, array $settings): array
    {
        $account = self::setting($settings, 'merchant_account');
        $signed = [$account, $reference, ...isset($data['amount']) ? [$data['amount'], $data['currency']] : []];

        return $this->send(self::API, [
            'transactionType' => $type,
            'apiVersion' => 1,
            'merchantAccount' => $account,
            'orderReference' => $reference,
            ...$data,
            'merchantSignature' => self::sign($signed, $settings),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<array-key, mixed>
     *
     * @throws PaymentFailed
     */
    private function send(string $url, array $data, bool $form = false): array
    {
        try {
            $request = OutgoingRequest::make()->acceptJson();
            /** @var ClientResponse $response */
            $response = ($form ? $request->asForm() : $request->asJson())->post($url, $data);
        } catch (ConnectionException) {
            // its text holds the address
            throw PaymentFailed::unanswered();
        }

        $answer = $response->successful() ? $response->json() : null;

        // a refusal comes as a 200 with a code of its own
        return is_array($answer) ? $answer : throw PaymentFailed::unanswered();
    }
}
