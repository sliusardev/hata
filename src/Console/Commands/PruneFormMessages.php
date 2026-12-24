<?php

namespace Hata\Console\Commands;

use Hata\Inbox\Messages;
use Hata\Models\InboxMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:forms-prune')]
#[Description('Delete the messages of the public forms older than hata.forms.retention_months, when hata.forms.prune is on')]
class PruneFormMessages extends Command
{
    public const int MAX_MONTHS = 120;

    private const int CHUNK = 1000;

    public function handle(Messages $messages): int
    {
        if (config('hata.forms.prune') !== true) {
            $this->components->info('The messages are kept (hata.forms.prune is off).');

            return self::SUCCESS;
        }

        $months = filter_var(config('hata.forms.retention_months'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_MONTHS]]);

        if ($months === false) {
            $this->components->error('hata.forms.retention_months must be a whole number of months, 1 to '.self::MAX_MONTHS.'. Nothing was deleted.');

            return self::FAILURE;
        }

        $removed = 0;

        // by key and in chunks, so no statement locks the table for long
        while (($keys = $messages->olderThan($months)->limit(self::CHUNK)->pluck('id')->all()) !== []) {
            $messages->deleteDeliveries($keys);
            $removed += InboxMessage::query()->whereKey($keys)->toBase()->delete();
        }

        if ($removed > 0) {
            $messages->forgetCount();
        }

        $this->components->info("Removed {$removed} form message(s).");

        return self::SUCCESS;
    }
}
