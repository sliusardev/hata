<?php

namespace Hata\Payments;

/**
 * A line of a payment's history (`PaymentEvent`): what was asked, with the person who did, and what the provider said.
 */
enum PaymentEventType: string
{
    case Created = 'created';
    case AmountChanged = 'amount_changed';
    case Started = 'started';
    case Held = 'held';
    case Paid = 'paid';
    case Released = 'released';
    case Failed = 'failed';
    case Expired = 'expired';
    case AttemptCancelled = 'attempt_cancelled';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case Flagged = 'flagged';
    case Checked = 'checked';
    case CaptureAsked = 'capture_asked';
    case ReleaseAsked = 'release_asked';
    case RefundAsked = 'refund_asked';
    case CaptureRefused = 'capture_refused';
    case ReleaseRefused = 'release_refused';
    case RefundRefused = 'refund_refused';

    public static function of(AttemptState $state): self
    {
        return match ($state) {
            AttemptState::Pending => self::Started,
            AttemptState::Held => self::Held,
            AttemptState::Paid => self::Paid,
            AttemptState::Released => self::Released,
            AttemptState::Failed => self::Failed,
            AttemptState::Expired => self::Expired,
            AttemptState::Cancelled => self::AttemptCancelled,
        };
    }

    public static function asked(PaymentOperation $operation): self
    {
        return self::from($operation->value.'_asked');
    }

    /**
     * The provider refused it, or says after a while that it was never done.
     */
    public static function refused(PaymentOperation $operation): self
    {
        return self::from($operation->value.'_refused');
    }

    /**
     * The name in the current language, for the admin.
     */
    public function label(): string
    {
        return (string) __('hata::payments.events.'.$this->value);
    }
}
