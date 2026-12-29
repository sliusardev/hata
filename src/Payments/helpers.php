<?php

use Hata\Models\Payment;
use Hata\Payments\PaymentAddresses;

if (! function_exists('hata_payment_url')) {
    /**
     * The address of a payment's page, for a "Pay" link or button: permanent, and opening it starts nothing.
     */
    function hata_payment_url(Payment $payment): string
    {
        return PaymentAddresses::page($payment);
    }
}
