<?php

namespace Hata\Console\Commands;

use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:security-prune')]
#[Description('Delete the security events older than 30 days, and forget the addresses of older sign-ups')]
class PruneSecurityEvents extends Command
{
    private const int DAYS = 30;

    public function handle(): int
    {
        $before = now()->subDays(self::DAYS);
        $removed = SecurityEvent::query()->where('last_at', '<', $before)->toBase()->delete();
        $forgotten = SignUp::query()->whereNotNull('ip')->where('created_at', '<', $before)->toBase()->update(['ip' => null]);

        $this->components->info("Removed {$removed} security event(s), forgot the address of {$forgotten} sign-up(s).");

        return self::SUCCESS;
    }
}
