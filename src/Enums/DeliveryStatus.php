<?php

namespace Hata\Enums;

/**
 * Where the delivery of a message through one channel stands (`InboxDelivery`).
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
}
