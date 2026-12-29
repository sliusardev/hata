<?php

namespace Hata\Payments;

use Hata\Models\Payment;
use Hata\Models\PaymentGateway;

/**
 * The public addresses of payments, all under `hata.payments.path`.
 */
final class PaymentAddresses
{
    /**
     * The page of a payment, permanent.
     */
    public static function page(Payment $payment): string
    {
        return route('payments.show', ['token' => $payment->token]);
    }

    /**
     * Where a provider sends the buyer back to.
     */
    public static function return(Payment $payment): string
    {
        return route('payments.return', ['token' => $payment->token]);
    }

    /**
     * Where a gateway's notices go; also typed into the cabinet of a provider that wants it there.
     */
    public static function notify(PaymentGateway $gateway): string
    {
        return route('payments.notify', ['gatewayKey' => $gateway->key]);
    }
}
