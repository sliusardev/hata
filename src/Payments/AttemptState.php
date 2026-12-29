<?php

namespace Hata\Payments;

/**
 * Where one try at a provider stands, as the provider says it. `Paid` is money taken, also when it was given back since
 * (`Notice::$refunded`). A hold that ended without a capture is `Released`, whatever the provider calls it: after `Held`
 * nothing but `Paid` and `Released` is believed.
 */
enum AttemptState: string
{
    case Pending = 'pending';
    case Held = 'held';
    case Paid = 'paid';
    case Released = 'released';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * Whether a notice of `$next` moves it: forward only, whatever order the notices come in, and money taken or held is
     * believed after a failure, an expiry or a cancellation too.
     */
    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Pending => $next !== self::Pending,
            self::Failed, self::Expired, self::Cancelled => in_array($next, [self::Held, self::Paid, self::Released], true),
            self::Held => $next === self::Paid || $next === self::Released,
            self::Released => $next === self::Paid,
            self::Paid => false,
        };
    }

    /**
     * The name in the current language, for the admin.
     */
    public function label(): string
    {
        return (string) __('hata::payments.attempt_states.'.$this->value);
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
            self::Failed => 'red',
            self::Released, self::Expired, self::Cancelled => 'zinc',
        };
    }
}
