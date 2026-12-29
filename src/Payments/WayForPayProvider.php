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

    /**
     * Codes that say the money is being moved, or may be: none of them is a "no".
     */
    private const array UNSETTLED = [self::DONE, 1131, 1132, 1134, 1138];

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
        $body = $request->getContent();
        $order = json_decode($body, true);
        $signature = is_array($order) ? ($order['merchantSignature'] ?? null) : null;

        if (! is_array($order) || ! is_string($signature)
            || ($order['merchantAccount'] ?? null) !== self::setting($settings, 'merchant_account')
            || ! self::signed($order, $body, $signature, $settings)) {
            throw PaymentFailed::because('signature');
        }

        $reference = $order['orderReference'] ?? null;
        $attempt = is_string($reference) ? PaymentAttempt::query()->where('reference', $reference)->first() : null;

        if ($attempt === null) {
            // an order of nobody: `Cashier` refuses it
            return is_string($reference) ? new Notice($reference, null, AttemptState::Pending) : null;
        }

        // the signature does not cover it, so it is not believed
        unset($order['refundAmount']);

        if (! in_array(self::statusOf($order), ['refunded', 'voided'], true) || ! $attempt->wasTaken()) {
            return self::read($order, $attempt);
        }

        // money went back, and how much of it is gone in all is asked for
        try {
            $told = $this->status($attempt, $settings);
        } catch (PaymentFailed) {
            throw PaymentFailed::unanswered();
        }

        // not counted yet: WayForPay is to tell it again, or nobody would ask later
        return ($told->refunded ?? 0) > 0 ? $told : throw PaymentFailed::unanswered();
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
        $status = self::statusOf($order);
        $amount = self::sum($order, 'amount');
        $refunded = self::sum($order, 'refundAmount');
        $back = in_array($status, ['refunded', 'voided'], true);
        $captured = null;

        $state = match (true) {
            $status === 'inprocessing', $status === 'pending' => AttemptState::Pending,
            $status === 'waitingauthcomplete' => AttemptState::Held,
            $status === 'approved' => AttemptState::Paid,
            $status === 'expired' => $attempt->state === AttemptState::Held ? AttemptState::Released : AttemptState::Expired,
            $status === 'declined' => AttemptState::Failed,
            $back => $attempt->wasTaken() ? AttemptState::Paid : AttemptState::Released,
            $status === 'refundinprocessing' => $attempt->state,
            default => null,
        };

        if ($state === null) {
            return null;
        }

        $awaited = $state === AttemptState::Paid && $attempt->awaitsRefund();

        if ($back && $state === AttemptState::Paid) {
            // a total of nothing is one not counted yet: of a refund asked here the sum is known, of another it is not
            if (($refunded ?? 0) === 0) {
                $refunded = $awaited ? $attempt->refunded_amount + (int) $attempt->payment()->value('operation_amount') : null;
            }

            // the sum of this message may be the one that went back
            $amount = $attempt->amount;
        }

        // a capture of a part may name the smaller sum as the order's
        if ($status === 'approved' && $attempt->state === AttemptState::Held && $amount !== null && $amount < $attempt->amount) {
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
            // without a total nothing says that an asked refund was not made
            busy: in_array($status, ['inprocessing', 'pending', 'refundinprocessing'], true) || ($awaited && $refunded === null),
        );
    }

    /**
     * The status in lowercase: the documents write it in more than one way.
     *
     * @param  array<array-key, mixed>  $order
     */
    private static function statusOf(array $order): string
    {
        return is_string($order['transactionStatus'] ?? null) ? strtolower($order['transactionStatus']) : '';
    }

    /**
     * Whether the message is signed with our key. JSON forgets how a sum was written (`100.50`), and that text is what
     * was signed, so it is tried too.
     *
     * @param  array<array-key, mixed>  $order
     * @param  array<string, mixed>  $settings
     */
    private static function signed(array $order, string $body, string $signature, array $settings): bool
    {
        $values = self::fields($order, 'merchantAccount', 'orderReference', 'amount', 'currency', 'authCode', 'cardPan', 'transactionStatus', 'reasonCode');

        if (hash_equals(self::sign($values, $settings), $signature)) {
            return true;
        }

        if (preg_match('/"amount"\s*:\s*([0-9]+(?:\.[0-9]+)?)/', $body, $written) !== 1) {
            return false;
        }

        return hash_equals(self::sign(array_values(array_replace($values, [2 => $written[1]])), $settings), $signature);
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

        // it may have been done all the same
        if ($code === null || in_array($code, self::UNSETTLED, true)) {
            return PaymentFailed::unanswered();
        }

        return new PaymentFailed('hata::payments.errors.'.($code === self::BAD_SIGNATURE ? 'keys' : 'refused'), (string) $code);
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

        if (! in_array(self::statusOf($answer), ['refunded', 'voided', 'refundinprocessing'], true) && ! in_array(self::code($answer), [self::DONE, 1138], true)) {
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
