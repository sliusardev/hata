<?php

namespace Hata\Console\Commands;

use Hata\Security\Blocklist;
use Hata\Security\Network;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:unblock {address : An address or a network, such as 203.0.113.7}')]
#[Description('Let an address in again: remove every block that covers it')]
class UnblockAddress extends Command
{
    public function handle(Blocklist $blocklist): int
    {
        $address = Network::parse((string) $this->argument('address'));

        if ($address === null) {
            $this->components->error('This is not an address.');

            return self::FAILURE;
        }

        $removed = $blocklist->unblock($address);

        $this->components->info($removed->isEmpty()
            ? "{$address->label()} is not blocked."
            : 'Removed: '.$removed->pluck('network')->implode(', ').'.');

        return self::SUCCESS;
    }
}
