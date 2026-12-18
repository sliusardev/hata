<?php

namespace Hata\Console\Commands;

use Hata\Notifications\Notification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

#[Signature('hata:notifications-prune')]
#[Description('Delete the bell\'s notifications read more than hata.notifications.prune_read_after_days days ago')]
class PruneNotificationsCommand extends Command
{
    public function handle(): int
    {
        $days = config('hata.notifications.prune_read_after_days');

        if ($days === null) {
            $this->components->info('Read notifications are kept (hata.notifications.prune_read_after_days is null).');

            return self::SUCCESS;
        }

        $removed = DatabaseNotification::query()
            ->where('type', Notification::DATABASE_TYPE)
            ->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays(max(0, (int) $days)))
            ->delete();

        $this->components->info("Removed {$removed} read notification(s).");

        return self::SUCCESS;
    }
}
