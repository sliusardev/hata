<?php

namespace Hata\Payments;

use Hata\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * A payment service that takes no money, registered outside production only: its step is a page with "Pay" and "Refuse"
 * (`pay()` and `refuse()`). What a real service remembers is kept in the cache for a month; when that is gone, the
 * attempt itself is believed.
 */
final class TestProvider implements CancelsAttempts, ChecksSettings, HoldsPayments, PaymentProvider, ReceivesNotices, RefundsPayments, TakesReceiptLines
{
    private const string SIGNATURE = 'X-Signature';

    private const int KEEP_DAYS = 30;

    public static function type(): string
    {
        return 'test';
    }

    public function label(): string
    {
        return (string) __('hata::payments.providers.test');
    }

    public function schema(): array
    {
        return [];
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        $this->store($attempt->reference, [
            'state' => AttemptState::Pending->value,
            'amount' => $attempt->amount,
            'currency' => $attempt->currency,
            'mode' => $attempt->mode->value,
            'captured' => 0,
            'refunded' => 0,
        ]);

        return new ProviderView('hata::payments.test', ['reference' => $attempt->reference], 'test-'.$attempt->reference, now()->addDay());
    }

    /**
     * The buyer pressed "Pay": what the service would tell in its notice.
     *
     * @throws PaymentFailed when there is nothing to pay any more
     */
    public function pay(string $reference): Notice
    {
        $invoice = $this->pending($reference);

        return $this->change($reference, $invoice['mode'] === PaymentMode::Hold->value
            ? ['state' => AttemptState::Held->value]
            : ['state' => AttemptState::Paid->value, 'captured' => $invoice['amount']]);
    }

    /**
     * The buyer pressed "Refuse".
     *
     * @throws PaymentFailed when there is nothing to pay any more
     */
    public function refuse(string $reference): Notice
    {
        $this->pending($reference);

        return $this->change($reference, ['state' => AttemptState::Failed->value, 'code' => 'refused']);
    }

    /**
     * The call the service would make to the site, signed with the application's key.
     */
    public function noticeRequest(string $reference): Request
    {
        $body = (string) json_encode(['reference' => $reference]);
        $request = Request::create('/', 'POST', content: $body);
        $request->headers->set(self::SIGNATURE, self::sign($body));

        return $request;
    }

    public function notice(Request $request, array $settings): ?Notice
    {
        $body = $request->getContent();

        if (! hash_equals(self::sign($body), (string) $request->headers->get(self::SIGNATURE))) {
            throw PaymentFailed::because('signature');
        }

        $reference = json_decode($body, true)['reference'] ?? null;

        return is_string($reference) && $this->invoice($reference) !== null ? $this->say($reference) : null;
    }

    public function acknowledge(Notice $notice, array $settings): Response
    {
        return new Response;
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        $this->remember($attempt);

        return $this->say($attempt->reference);
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->remember($attempt, AttemptState::Held);
        $this->change($attempt->reference, ['state' => AttemptState::Paid->value, 'captured' => $amount]);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->remember($attempt, AttemptState::Held);
        $this->change($attempt->reference, ['state' => AttemptState::Released->value]);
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
        $invoice = $this->remember($attempt, AttemptState::Paid);

        if ($invoice['captured'] < $invoice['refunded'] + $amount) {
            throw PaymentFailed::because('refund_too_much');
        }

        $this->change($attempt->reference, ['refunded' => $invoice['refunded'] + $amount]);
    }

    public function refundsPart(): bool
    {
        return true;
    }

    public function cancel(PaymentAttempt $attempt, array $settings): void
    {
        $this->remember($attempt, AttemptState::Pending);
        $this->change($attempt->reference, ['state' => AttemptState::Cancelled->value]);
    }

    public function check(array $settings): void {}

    private static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, (string) config('app.key'));
    }

    /**
     * The invoice of an attempt, made of the attempt when the cache has lost it.
     *
     * @return array<string, mixed>
     *
     * @throws PaymentFailed when it is not in the state the call needs
     */
    private function remember(PaymentAttempt $attempt, ?AttemptState $needed = null): array
    {
        $invoice = $this->invoice($attempt->reference);

        if ($invoice === null) {
            $invoice = [
                'state' => $attempt->state->value,
                'amount' => $attempt->amount,
                'currency' => $attempt->payment->currency,
                'mode' => $attempt->payment->mode->value,
                'captured' => $attempt->captured_amount,
                'refunded' => $attempt->refunded_amount,
            ];
            $this->store($attempt->reference, $invoice);
        }

        if ($needed !== null && $invoice['state'] !== $needed->value) {
            throw PaymentFailed::because('refused');
        }

        return $invoice;
    }

    /**
     * @return array<string, mixed>
     */
    private function pending(string $reference): array
    {
        $invoice = $this->invoice($reference);

        return $invoice !== null && $invoice['state'] === AttemptState::Pending->value ? $invoice : throw PaymentFailed::because('closed');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function change(string $reference, array $changes): Notice
    {
        $this->store($reference, [...$this->invoice($reference) ?? [], ...$changes]);

        return $this->say($reference);
    }

    private function say(string $reference): Notice
    {
        $invoice = $this->invoice($reference) ?? throw PaymentFailed::because('unknown_attempt');
        $state = AttemptState::from($invoice['state']);

        return new Notice(
            $reference,
            'test-'.$reference,
            $state,
            $invoice['amount'],
            $invoice['currency'],
            captured: $state === AttemptState::Paid ? $invoice['captured'] : null,
            refunded: $invoice['refunded'],
            code: $invoice['code'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function invoice(string $reference): ?array
    {
        return Cache::get('hata:payments-test:'.$reference);
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function store(string $reference, array $invoice): void
    {
        Cache::put('hata:payments-test:'.$reference, $invoice, now()->addDays(self::KEEP_DAYS));
    }
}
