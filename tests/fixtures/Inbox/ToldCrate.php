<?php

namespace Tests\Fixtures\Inbox;

use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverable;
use Hata\Channels\HasDeliveries;
use Tests\Fixtures\Resources\Crate;

/**
 * The same with a trash.
 */
class ToldCrate extends Crate implements Deliverable
{
    use HasDeliveries;

    public function toChannelMessage(): ChannelMessage
    {
        return new ChannelMessage(title: "Crate {$this->name}", event: 'crate.told', payload: ['message' => ['number' => $this->id]]);
    }
}
