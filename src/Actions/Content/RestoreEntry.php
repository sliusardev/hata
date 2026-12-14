<?php

namespace Hata\Actions\Content;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;
use Illuminate\Support\Facades\Gate;

/**
 * Blocks list only; removed in roadmap item 7. A block type's record is flat and its internal path stays held while
 * it is in the trash (the unique index counts trashed rows), so a restore only takes it out of the trash.
 */
class RestoreEntry
{
    public function handle(HataUser $actor, Entry $entry): Entry
    {
        Gate::forUser($actor)->authorize('restore', $entry);

        if ($entry->trashed()) {
            $entry->restore();
        }

        return $entry;
    }
}
