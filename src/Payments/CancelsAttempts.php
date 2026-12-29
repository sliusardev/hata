<?php

namespace Hata\Payments;

use Hata\Models\PaymentAttempt;

/**
 * For a provider that can withdraw what the buyer has not paid yet.
 */
interface CancelsAttempts
{
    /**
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed when it is too late, or not possible
     */
    public function cancel(PaymentAttempt $attempt, array $settings): void;
}
