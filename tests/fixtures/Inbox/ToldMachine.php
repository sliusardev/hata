<?php

namespace Tests\Fixtures\Inbox;

use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverable;
use Hata\Channels\HasDeliveries;
use Tests\Fixtures\Resources\Machine;

/**
 * A site's own record the channels tell of.
 */
class ToldMachine extends Machine implements Deliverable
{
    use HasDeliveries;

    public function toChannelMessage(): ChannelMessage
    {
        return new ChannelMessage(title: "Machine {$this->name}", event: 'machine.told', payload: ['message' => ['number' => $this->id]]);
    }
}
