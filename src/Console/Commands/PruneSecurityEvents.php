<?php

namespace Hata\Console\Commands;

use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Security\HeldMails;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:security-prune')]
#[Description('Delete the security events older than 30 days and the held letters older than 14, and forget the addresses of older sign-ups')]
class PruneSecurityEvents extends Command
{
    private const int DAYS = 30;

    public function handle(HeldMails $letters): int
    {
        $before = now()->subDays(self::DAYS);
        $removed = SecurityEvent::query()->where('last_at', '<', $before)->toBase()->delete();
        $forgotten = SignUp::query()->whereNotNull('ip')->where('created_at', '<', $before)->toBase()->update(['ip' => null]);

        $deleted = $letters->prune();

        $this->components->info("Removed {$removed} security event(s), forgot the address of {$forgotten} sign-up(s), deleted {$deleted} held letter(s).");

        return self::SUCCESS;
    }
}
