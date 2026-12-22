<?php

namespace Hata\Inbox;

use Hata\Models\InboxDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one delivery. One try, for the retries are the row's own (`Deliverer`): the job is only a wake-up call, and one
 * whose delivery is gone, sent or not due does nothing.
 */
final class DeliverMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Below the queues' usual `retry_after` (90) and the time a delivery is claimed for. */
    public int $timeout = 60;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue(config('hata.forms.queue'));
    }

    public function handle(Deliverer $deliverer): void
    {
        $delivery = InboxDelivery::query()->find($this->deliveryId);

        if ($delivery !== null) {
            $deliverer->deliver($delivery);
        }
    }
}
