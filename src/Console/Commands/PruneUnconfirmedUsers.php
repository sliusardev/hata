<?php

namespace Hata\Console\Commands;

use Hata\Security\MailPause;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use Hata\Security\UnconfirmedAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('hata:users-prune-unconfirmed')]
#[Description('Delete the accounts that signed up themselves and did not confirm an email in hata.security.unconfirmed_days days')]
class PruneUnconfirmedUsers extends Command
{
    public const int MAX_DAYS = 365;

    public function handle(UnconfirmedAccounts $accounts, SecurityLog $log, MailPause $pause): int
    {
        $days = filter_var(config('hata.security.unconfirmed_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_DAYS]]);

        if ($days === false) {
            $this->components->error('hata.security.unconfirmed_days must be a whole number of days, 0 to '.self::MAX_DAYS.'. Nothing was deleted.');

            return self::FAILURE;
        }

        // switched off, maybe since the mail does not work: then it is not the people's fault
        if ($days === 0 || config('hata.panel.registration_confirms_email') !== true) {
            $this->components->info('Unconfirmed accounts are kept.');

            return self::SUCCESS;
        }

        // nobody can confirm: the letters wait
        if ($pause->isOnNow()) {
            $this->components->info('The mail is paused: unconfirmed accounts are kept.');

            return self::SUCCESS;
        }

        $removed = 0;
        $kept = 0;

        foreach ($accounts->query()->where('updated_at', '<', now()->subDays($days))->lazyById(200) as $signUp) {
            try {
                $accounts->delete($signUp) ? $removed++ : $kept++;
            } catch (Throwable $exception) {
                $kept++;
                Log::warning('An unconfirmed account could not be deleted.', ['user' => $signUp->user_id, 'exception' => $exception::class]);
            }
        }

        if ($removed > 0) {
            $log->add(SecurityEventType::AccountsDeleted, null, ['count' => $removed]);
        }

        $this->components->info("Removed {$removed} unconfirmed account(s), kept {$kept}.");

        return self::SUCCESS;
    }
}
