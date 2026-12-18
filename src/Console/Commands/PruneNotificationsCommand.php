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

        $whole = filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($whole === false) {
            $this->components->error('hata.notifications.prune_read_after_days must be a whole number of days (0 or more) or null, not ['.(is_scalar($days) ? $days : get_debug_type($days)).']. Nothing was deleted.');

            return self::FAILURE;
        }

        $removed = DatabaseNotification::query()
            ->where('type', Notification::DATABASE_TYPE)
            ->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays($whole))
            ->delete();

        $this->components->info("Removed {$removed} read notification(s).");

        return self::SUCCESS;
    }
}
