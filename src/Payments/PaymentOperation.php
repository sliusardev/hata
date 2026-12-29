<?php

namespace Hata\Payments;

/**
 * What the provider was asked to do with the money and has not confirmed yet (`Payment::$operation`).
 */
enum PaymentOperation: string
{
    case Capture = 'capture';
    case Release = 'release';
    case Refund = 'refund';
}
