<?php

namespace Hata\Payments;

use Hata\Models\PaymentAttempt;

/**
 * For a provider that can hold the money on the card. Both calls only ask: what was done is read from `status()` or a
 * notice.
 */
interface HoldsPayments
{
    /**
     * Takes the held money or, where `capturesPart()`, a part of it; the rest goes back to the buyer.
     *
     * @param  list<PaymentLine>  $lines  for a receipt, empty when none are to be sent
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function capture(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void;

    /**
     * Gives the held money back untaken.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function release(PaymentAttempt $attempt, array $settings): void;

    /**
     * How many days the service keeps a hold.
     */
    public function holdDays(): int;

    public function capturesPart(): bool;
}
