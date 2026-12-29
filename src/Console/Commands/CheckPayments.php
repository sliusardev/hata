<?php

namespace Hata\Console\Commands;

use Hata\Payments\PaymentsCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:payments-check')]
#[Description('Ask the payment services about payments whose notice may be lost, and warn of holds that end soon')]
class CheckPayments extends Command
{
    public function handle(PaymentsCheck $check): int
    {
        $asked = $check->ask();
        $warned = $check->warn();

        $this->components->info("Checked {$asked} payment(s). Warned of {$warned} hold(s).");

        return self::SUCCESS;
    }
}
