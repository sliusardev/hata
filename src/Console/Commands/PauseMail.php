<?php

namespace Hata\Console\Commands;

use Hata\Security\MailPause;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:mail-pause')]
#[Description('Pause the mail: every letter is held until hata:mail-resume')]
class PauseMail extends Command
{
    public function handle(MailPause $pause): int
    {
        $this->components->info($pause->on(null)
            ? 'The mail is paused. Letters are held until hata:mail-resume.'
            : 'The mail is paused already.');

        return self::SUCCESS;
    }
}
