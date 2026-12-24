<?php

namespace Hata\Console\Commands;

use Hata\Outbox\Layouts;
use Hata\Outbox\Outbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\View;

#[Signature('hata:mail-layout {message : The key of the message, e.g. shop.order-team} {name : The name of the new layout, e.g. compact} {--from= : The package\'s layout to copy, the first one by default}')]
#[Description('Write an email layout of the site as a copy of a ready one')]
class MakeMailLayout extends Command
{
    public function handle(Outbox $outbox, Layouts $layouts, Filesystem $files): int
    {
        $message = $outbox->message((string) $this->argument('message'));
        $name = (string) $this->argument('name');

        if ($message === null) {
            $this->components->error('No message has this key. Registered: '.(implode(', ', array_map(fn ($entry): string => $entry->key, $outbox->all())) ?: 'none').'.');

            return self::FAILURE;
        }

        if (! $layouts->isName($name)) {
            $this->components->error('A name is lowercase letters and digits joined by hyphens, and does not end in "-text".');

            return self::FAILURE;
        }

        $ready = $message->layouts();
        $from = (string) ($this->option('from') ?? array_key_first($ready));

        if (! isset($ready[$from])) {
            $this->components->error('The package has no such layout. It has: '.implode(', ', array_keys($ready)).'.');

            return self::FAILURE;
        }

        $folder = $layouts->folder($message::key());
        $copies = ["{$folder}/{$name}.blade.php" => $ready[$from]];

        if (View::exists("{$ready[$from]}-text")) {
            $copies["{$folder}/{$name}-text.blade.php"] = "{$ready[$from]}-text";
        }

        foreach (array_keys($copies) as $target) {
            if ($files->exists($target)) {
                $this->components->error("The file exists already: {$target}");

                return self::FAILURE;
            }
        }

        $files->ensureDirectoryExists($folder);

        foreach ($copies as $target => $view) {
            $files->copy(View::getFinder()->find($view), $target);
            $this->components->info("Written: {$target}");
        }

        return self::SUCCESS;
    }
}
