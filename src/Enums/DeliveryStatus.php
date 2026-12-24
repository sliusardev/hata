<?php

namespace Hata\Enums;

/**
 * Where the delivery of a message through one channel stands (`ChannelDelivery`).
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';

    /**
     * The name in the current language.
     */
    public function label(): string
    {
        return (string) __('hata::inbox.delivery_status.'.$this->value);
    }

    /**
     * Its badge's Flux color.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Sent => 'green',
            self::Failed => 'red',
        };
    }
}
