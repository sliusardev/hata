<?php

namespace Hata\Payments;

use Hata\Models\PaymentAttempt;
use Illuminate\Http\Request;

/**
 * For a provider that takes the money only when the site says so, after the buyer approved it there and came back.
 */
interface CompletesOnReturn
{
    /**
     * Takes (or holds) the money the buyer approved. A buyer who came back without approving is a `Pending` notice or a
     * `PaymentFailed`: it is asked again when they return again.
     *
     * @param  array<string, mixed>  $settings
     *
     * @throws PaymentFailed
     */
    public function complete(PaymentAttempt $attempt, Request $request, array $settings): Notice;
}
