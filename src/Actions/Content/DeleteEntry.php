<?php

namespace Hata\Actions\Content;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\MediaUsage;
use Hata\Models\ResourceRedirect;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\HomePage;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Blocks list only; removed in roadmap item 7. Its `purge()` is also the block types' prune's (`PruneEntryTrash`).
 */
class DeleteEntry
{
    /**
     * Deletes a record in the trash for good, with every trashed record under its path (same type and language),
     * whenever each was trashed: none may be left with a path under a prefix that is free again. Nothing live can be
     * under a trashed record (trashing takes the live descendants along, and a trashed record is never a valid
     * parent), and only trashed rows are touched. The redirects to the records go with them, their media
     * usages are removed, and a group left without records goes too, with its usages.
     *
     * @throws ProtectedActionException when the record is not in the trash
     */
    public function handle(HataUser $actor, Entry $entry): void
    {
        Gate::forUser($actor)->authorize('forceDelete', $entry);

        if (! $entry->trashed()) {
            throw ProtectedActionException::because('hata::content.entry.not_trashed');
        }

        DB::transaction(fn (): int => $this->purge($entry->newCollection([$entry])));

        $entry->exists = false;
    }

    /**
     * Removes trashed records for good with every trashed record under their paths, without authorization (for
     * this action and PruneEntryTrash, inside their transaction): their media usages and redirects, the rows, then the
     * groups left without any record, trashed ones counted, with their usages. Seven queries whatever the number of
     * records (six for block types' records, which have no redirects).
     *
     * The selection locks its rows (`lockForUpdate()`), and the usage and row deletes are limited to rows still in
     * the trash, so a record another request restored before the lock was taken (or, on SQLite, which has no row
     * locks, before this transaction's first write) is left alive with its usages and redirects.
     *
     * @param  Collection<int, Entry>  $records  Trashed records with at least `id`, `type`, `locale` and `path`.
     * @return int How many records were removed, those under them included.
     */
    public function purge(Collection $records): int
    {
        if ($records->isEmpty()) {
            return 0;
        }

        $entries = Entry::onlyTrashed()
            ->where(function (Builder $query) use ($records): void {
                $query->whereKey($records->modelKeys());

                foreach ($records as $record) {
                    $query->orWhere(fn (Builder $query) => $query->under($record->type, $record->locale, $record->path));
                }
            })
            ->lockForUpdate()
            ->get(['id', 'entry_group_id', 'type']);

        $ids = $entries->modelKeys();
        $groupIds = array_values(array_unique($entries->map(fn (Entry $entry): int => (int) $entry->entry_group_id)->all()));

        // The chosen home page goes for good: the setting goes with it, in this transaction (the config follows after commit).
        $homeId = app(HomePage::class)->id();

        if ($homeId !== null && in_array($homeId, $ids, true)) {
            app(SiteSettings::class)->put(['home_page' => null]);
        }

        MediaUsage::query()
            ->where('usable_type', (new Entry)->getMorphClass())
            ->whereIn('usable_id', Entry::onlyTrashed()->whereKey($ids)->select('id'))
            ->delete();

        // a block type's records have no addresses, so no redirects (an unknown type's might)
        $addressed = $entries->pluck('type')->unique()->filter(fn (string $type): bool => app(ContentTypes::class)->find($type)?->routable() ?? true)->values()->all();

        if ($addressed !== []) {
            ResourceRedirect::query()
                ->whereIn('resource', $addressed)
                ->whereIn('record_key', Entry::onlyTrashed()->whereKey($ids)->select('id'))
                ->delete();
        }

        $removed = (int) Entry::onlyTrashed()->whereKey($ids)->forceDelete();

        EntryGroup::deleteEmptied($groupIds);

        return $removed;
    }
}
