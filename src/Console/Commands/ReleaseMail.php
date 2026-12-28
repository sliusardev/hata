<?php

namespace Hata\Console\Commands;

use Hata\Security\HeldMails;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:mail-release')]
#[Description('Send the letters held while the mail was paused, hata.security.mails_per_minute at a time')]
class ReleaseMail extends Command
{
    public function handle(HeldMails $letters): int
    {
        $sent = $letters->release();

        $this->components->info("Sent {$sent} held letter(s).");

        return self::SUCCESS;
    }
}
