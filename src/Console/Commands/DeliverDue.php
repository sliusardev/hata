<?php

namespace Hata\Console\Commands;

use Hata\Channels\Deliverer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:deliver')]
#[Description('Send what the channels have due: failed ones whose next attempt has come, and what no queue job took')]
class DeliverDue extends Command
{
    public function handle(Deliverer $deliverer): int
    {
        $sent = $deliverer->due();

        $this->components->info("Sent {$sent} message(s).");

        return self::SUCCESS;
    }
}
