<?php

namespace Hata\Events;

use Hata\Models\Payment;
use Hata\Payments\PaymentState;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment's state, captured or refunded sum, or flag changed: for the code of the record it is for. Dispatched once a
 * change, after it is committed; a listener that throws is reported and costs nothing else.
 * `$from` is the state before, the same as the present one when only a sum or the flag changed (a refund).
 *
 * It is delivered at most once: when the process ends between the commit and the listener, or the listener throws, it is
 * not told again. So queue the listener (`ShouldQueue`, which the queue retries), and let a module that must not miss
 * money reconcile from the record itself (`paidAmount()`), on a schedule or when it is opened.
 */
final class PaymentChanged
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly PaymentState $from) {}
}
