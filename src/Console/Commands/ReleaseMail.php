<?php

namespace Hata\Console\Commands;

use Hata\Security\HeldMails;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

#[Signature('hata:mail-release')]
#[Description('Send the letters held while the mail was paused, hata.security.mails_per_minute at a time')]
class ReleaseMail extends Command
{
    public function handle(HeldMails $letters): int
    {
        try {
            $sent = $letters->release();
        } catch (QueryException $exception) {
            // every minute, on a site that is not migrated yet
            Log::warning('The held letters could not be read.', ['exception' => $exception::class]);
            $this->components->warn('The held letters could not be read. Are the migrations run?');

            return self::SUCCESS;
        }

        $this->components->info("Sent {$sent} held letter(s).");

        return self::SUCCESS;
    }
}
