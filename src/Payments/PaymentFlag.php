<?php

namespace Hata\Payments;

/**
 * Why a person must look at a payment. The flag goes once the money it is about was given back; the history keeps it.
 */
enum PaymentFlag: string
{
    /** Money came for a payment that was cancelled or released. */
    case Late = 'late';

    /** The amount or the currency is not what is owed. */
    case Mismatch = 'mismatch';

    /** Money came twice, through two attempts. */
    case Twice = 'twice';

    /** Money went back that nobody asked for here: in the provider's cabinet, or as a chargeback. */
    case Unasked = 'unasked';

    /**
     * The name in the current language, for the admin.
     */
    public function label(): string
    {
        return (string) __('hata::payments.flags.'.$this->value);
    }
}
