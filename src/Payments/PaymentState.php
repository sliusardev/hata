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

    /**
     * The name in the current language, for the admin.
     */
    public function label(): string
    {
        return (string) __('hata::payments.states.'.$this->value);
    }

    /**
     * Its badge's Flux color.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Held => 'blue',
            self::Paid => 'green',
            self::Released, self::Cancelled => 'zinc',
        };
    }
}
