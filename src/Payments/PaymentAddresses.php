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
        return url(self::path().'/'.$payment->token);
    }

    /**
     * Where a provider sends the buyer back to.
     */
    public static function return(Payment $payment): string
    {
        return self::page($payment).'/return';
    }

    /**
     * Where a gateway's notices go; also typed into the cabinet of a provider that wants it there.
     */
    public static function notify(PaymentGateway $gateway): string
    {
        return url(self::path().'/notify/'.$gateway->key);
    }

    private static function path(): string
    {
        return (string) config('hata.payments.path');
    }
}
