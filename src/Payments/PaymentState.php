<?php

namespace Hata\Payments;

/**
 * Where a payment stands. A declined or expired attempt leaves it pending; a refund leaves it paid, with its
 * `refunded_amount`.
 */
enum PaymentState: string
{
    case Pending = 'pending';
    case Held = 'held';
    case Paid = 'paid';
    case Released = 'released';
    case Cancelled = 'cancelled';
}
