<?php

namespace Hata\Console\Commands;

use Hata\Exports\Exports;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('hata:exports-prune')]
#[Description('Delete the files of queued exports older than hata.exports.keep_days days')]
class PruneExportsCommand extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk((string) config('hata.exports.disk'));
        $before = now()->subDays(max(1, (int) config('hata.exports.keep_days')))->getTimestamp();
        $old = array_values(array_filter($disk->files(Exports::FOLDER), fn (string $file): bool => $disk->lastModified($file) < $before));

        $disk->delete($old);
        $this->components->info('Removed '.count($old).' export file(s).');

        return self::SUCCESS;
    }
}
