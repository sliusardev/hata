<?php

namespace Hata\Console\Commands;

use Hata\Inbox\Deliverer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:forms-deliver')]
#[Description('Send the form messages that are due: failed ones whose next attempt has come, and what no queue job took')]
class DeliverFormMessages extends Command
{
    public function handle(Deliverer $deliverer): int
    {
        $sent = $deliverer->due();

        $this->components->info("Sent {$sent} form message(s).");

        return self::SUCCESS;
    }
}
