<?php

namespace Hata\Console\Commands;

use Hata\Models\SecurityEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:security-prune')]
#[Description('Delete the security events older than 30 days')]
class PruneSecurityEvents extends Command
{
    private const int DAYS = 30;

    public function handle(): int
    {
        $removed = SecurityEvent::query()->where('last_at', '<', now()->subDays(self::DAYS))->toBase()->delete();

        $this->components->info("Removed {$removed} security event(s).");

        return self::SUCCESS;
    }
}
