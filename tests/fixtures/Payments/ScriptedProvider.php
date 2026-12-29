<?php

namespace Tests\Fixtures\Payments;

use Closure;
use Hata\Forms\Components\TextInput;
use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptRequest;
use Hata\Payments\AttemptState;
use Hata\Payments\CancelsAttempts;
use Hata\Payments\CompletesOnReturn;
use Hata\Payments\HoldsPayments;
use Hata\Payments\NextStep;
use Hata\Payments\Notice;
use Hata\Payments\PaymentProvider;
use Hata\Payments\Redirect;
use Hata\Payments\RefundsPayments;
use Hata\Payments\TakesReceiptLines;
use Illuminate\Http\Request;

/**
 * A payment service that keeps what it was asked and does what a test tells it to (`$on['refund'] = fn () => …`). It
 * takes the money when the buyer comes back, captures and refunds only whole sums, and says "pending" until told
 * otherwise.
 */
class ScriptedProvider implements CancelsAttempts, CompletesOnReturn, HoldsPayments, PaymentProvider, RefundsPayments, TakesReceiptLines
{
    /**
     * @var list<array{0: string, 1: mixed}>
     */
    public static array $calls = [];

    /**
     * @var array<string, Closure>
     */
    public static array $on = [];

    public static function reset(): void
    {
        self::$calls = [];
        self::$on = [];
    }

    /**
     * @return list<mixed> what each call of the name was given
     */
    public static function given(string $call): array
    {
        return array_values(array_map(fn (array $made): mixed => $made[1], array_filter(self::$calls, fn (array $made): bool => $made[0] === $call)));
    }

    public static function type(): string
    {
        return 'scripted';
    }

    public function label(): string
    {
        return 'Scripted';
    }

    public function schema(): array
    {
        return [TextInput::make('shop'), TextInput::make('token')->password()];
    }

    public function supports(string $currency): bool
    {
        return in_array($currency, ['UAH', 'EUR'], true);
    }

    public function start(AttemptRequest $attempt, array $settings): NextStep
    {
        return $this->called('start', $attempt, $attempt, $settings)
            ?? new Redirect('https://pay.test/'.$attempt->reference, 'ext-'.$attempt->reference, now()->addDay(), ['session' => 's1']);
    }

    public function status(PaymentAttempt $attempt, array $settings): Notice
    {
        return $this->called('status', $attempt->reference, $attempt) ?? new Notice($attempt->reference, null, AttemptState::Pending);
    }

    public function complete(PaymentAttempt $attempt, Request $request, array $settings): Notice
    {
        return $this->called('complete', $request->query('approved'), $attempt)
            ?? new Notice(null, null, AttemptState::Paid, $attempt->amount, $attempt->payment->currency);
    }

    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->called('capture', [$amount, $lines], $attempt);
    }

    public function release(PaymentAttempt $attempt, array $settings): void
    {
        $this->called('release', $attempt->reference, $attempt);
    }

    public function holdDays(): int
    {
        return 9;
    }

    public function capturesPart(): bool
    {
        return false;
    }

    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void
    {
        $this->called('refund', [$attempt->reference, $amount], $attempt);
    }

    public function refundsPart(): bool
    {
        return false;
    }

    public function cancel(PaymentAttempt $attempt, array $settings): void
    {
        $this->called('cancel', $attempt->reference, $attempt);
    }

    private function called(string $call, mixed $given, mixed ...$arguments): mixed
    {
        self::$calls[] = [$call, $given];

        return isset(self::$on[$call]) ? (self::$on[$call])(...$arguments) : null;
    }
}
