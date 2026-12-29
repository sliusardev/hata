<?php

namespace Hata\Payments;

use Hata\Models\PaymentAttempt;

/**
 * For a provider that gives taken money back. The call only asks: the refund may come days later or be refused, which is
 * read from `status()` or a notice (`Notice::$refunded`, and `Notice::$busy` while the service works on it).
 */
interface RefundsPayments
{
    /**
     * @param  list<PaymentLine>  $lines  for a receipt, empty when none are to be sent
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function refund(PaymentAttempt $attempt, int $amount, array $lines, array $settings): void;

    public function refundsPart(): bool;
}
