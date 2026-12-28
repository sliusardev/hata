<?php

namespace Hata\Console\Commands;

use Hata\Security\MailPause;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:mail-resume {--drop=* : A kind of letters to delete instead of sending}')]
#[Description('Resume the mail: the held letters are sent by hata:mail-release')]
class ResumeMail extends Command
{
    public function handle(MailPause $pause): int
    {
        if (! $pause->isOnNow()) {
            $this->components->info('The mail is not paused.');

            return self::SUCCESS;
        }

        $waiting = $pause->waiting();
        $drop = [];

        foreach ((array) $this->option('drop') as $name) {
            $kinds = array_values(array_filter(array_keys($waiting), fn (string $kind): bool => $kind === $name || class_basename($kind) === $name));

            if ($kinds === []) {
                $this->components->error("No letters of the kind [{$name}] wait. The mail stays paused.");
                $this->list($waiting);

                return self::FAILURE;
            }

            $drop = [...$drop, ...$kinds];
        }

        $this->list($waiting, $drop);
        $pause->off(null, $drop);
        $this->components->info('The mail is resumed. hata:mail-release sends the held letters, every minute with the schedule.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $waiting
     * @param  list<string>  $drop
     */
    private function list(array $waiting, array $drop = []): void
    {
        foreach ($waiting as $kind => $count) {
            $this->components->twoColumnDetail(class_basename($kind), $count.(in_array($kind, $drop, true) ? ', deleted' : ''));
        }
    }
}
