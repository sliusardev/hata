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

        // filter_var() takes true as 1 and 30.0 as 30: only an int or a string of digits is a whole number of days here
        $whole = is_int($days) || is_string($days) ? filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;

        if ($whole === false) {
            $shown = is_string($days) || is_int($days) ? (string) $days : (is_scalar($days) ? var_export($days, true) : get_debug_type($days));
            $this->components->error('hata.notifications.prune_read_after_days must be a whole number of days (0 or more) or null, not ['.$shown.']. Nothing was deleted.');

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
