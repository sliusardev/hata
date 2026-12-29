<?php

namespace Hata\Payments;

/**
 * How a payment takes the money: at once, or held on the buyer's card until it is captured or released.
 */
enum PaymentMode: string
{
    case Charge = 'charge';
    case Hold = 'hold';
}
