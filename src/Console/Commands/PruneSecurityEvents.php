<?php

namespace Hata\Console\Commands;

use Hata\Models\ChannelDelivery;
use Hata\Models\SecurityEvent;
use Hata\Models\SignUp;
use Hata\Security\Blocklist;
use Hata\Security\HeldMails;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:security-prune')]
#[Description('Delete the security events older than 30 days, the held letters older than 14 and the blocks that have ended, and forget the addresses of older sign-ups')]
class PruneSecurityEvents extends Command
{
    private const int DAYS = 30;

    public function handle(HeldMails $letters, Blocklist $blocklist): int
    {
        $before = now()->subDays(self::DAYS);
        $old = SecurityEvent::query()->where('last_at', '<', $before);
        ChannelDelivery::query()->where('subject_type', (new SecurityEvent)->getMorphClass())->whereIn('subject_id', $old->clone()->select('id'))->delete();
        $removed = $old->toBase()->delete();
        $forgotten = SignUp::query()->whereNotNull('ip')->where('created_at', '<', $before)->toBase()->update(['ip' => null]);

        $deleted = $letters->prune();
        $blocklist->prune();

        $this->components->info("Removed {$removed} security event(s), forgot the address of {$forgotten} sign-up(s), deleted {$deleted} held letter(s).");

        return self::SUCCESS;
    }
}
