<?php

namespace Hata\Console\Commands;

use Hata\Actions\Resources\PruneRecordTrash;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hata:resources-prune-trash')]
#[Description('Delete for good the resource and content records whose time in the trash is over (blocks: hata:content-prune-trash)')]
class ResourcesPruneTrashCommand extends Command
{
    public function handle(PruneRecordTrash $prune): int
    {
        $removed = $prune->handle();

        $this->components->info("Removed {$removed} trashed record(s).");

        return self::SUCCESS;
    }
}
