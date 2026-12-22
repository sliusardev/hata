<?php

namespace Hata\Console\Commands;

use Hata\Exports\Exports;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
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

        // what an export left when its process died
        $work = storage_path(Exports::WORK_FOLDER);
        $stale = now()->subDay()->getTimestamp();

        foreach (File::isDirectory($work) ? [...File::directories($work), ...array_map(strval(...), File::files($work))] : [] as $path) {
            if (File::lastModified($path) < $stale) {
                File::isDirectory($path) ? File::deleteDirectory($path) : File::delete($path);
            }
        }

        $this->components->info('Removed '.count($old).' export file(s).');

        return self::SUCCESS;
    }
}
