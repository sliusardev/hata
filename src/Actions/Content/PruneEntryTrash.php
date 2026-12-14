<?php

namespace Hata\Actions\Content;

use Hata\Content\BlockType;
use Hata\Content\ContentType;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Block types only; removed in roadmap item 7. Content's routable types are pruned by the resources' prune
 * (`PruneRecordTrash`). Deletes for good the block types' records trashed more than `content.trash_days` days ago, in chunks, each in its own
 * transaction, together with every trashed record under their paths (DeleteEntry::purge()), so no trashed record is
 * left under a parent that is gone. A `content.trash_days` below 1 prunes nothing (a misconfiguration must not empty
 * the trash). No actor (decision 16): it runs from `hata:content-prune-trash`, scheduled daily.
 */
class PruneEntryTrash
{
    private const int CHUNK = 200;

    public function __construct(private readonly DeleteEntry $delete) {}

    /**
     * @return int How many records were removed.
     */
    public function handle(): int
    {
        $days = (int) config('hata.content.trash_days');

        if ($days < 1) {
            return 0;
        }

        $blocks = array_keys(array_filter(app(ContentTypes::class)->all(), fn (ContentType $type): bool => $type instanceof BlockType));

        if ($blocks === []) {
            return 0;
        }

        $removed = 0;
        $cutoff = now()->subDays($days);

        Entry::onlyTrashed()
            ->whereIn('type', $blocks)
            ->where('deleted_at', '<', $cutoff)
            ->select(['id', 'type', 'locale', 'path'])
            ->chunkById(self::CHUNK, function (Collection $entries) use (&$removed): void {
                $removed += DB::transaction(fn (): int => $this->delete->purge($entries));
            });

        return $removed;
    }
}
