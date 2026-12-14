<?php

namespace Hata\Console\Commands;

use Hata\Actions\Content\PruneEntryTrash;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Block types only; removed in roadmap item 7. Content's routable types are pruned by `hata:resources-prune-trash`.
 */
#[Signature('hata:content-prune-trash')]
#[Description('Delete for good the block records whose time in the trash is over (other content: hata:resources-prune-trash)')]
class PruneContentTrash extends Command
{
    public function handle(PruneEntryTrash $prune): int
    {
        $removed = $prune->handle();

        $this->components->info("Removed {$removed} trashed record(s).");

        return self::SUCCESS;
    }
}
