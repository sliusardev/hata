<?php

namespace Hata\Actions\Content;

use Hata\Contracts\AdminUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LinkTranslations
{
    /**
     * Moves `$joining` into the group of `$entry`, so it becomes `$entry`'s translation in its own language (what the
     * form's "Choose" does: `$entry` is the record being edited, `$joining` the record chosen for another language).
     * `$joining` leaves its own group (its former translations stay linked to each other) and takes `$entry`'s group's
     * shared values; `$entry` and its group do not move. A group left empty goes with its file usages.
     *
     * @param  Entry  $entry  the record whose group is joined; it stays where it is
     * @param  Entry  $joining  the record that moves into that group
     *
     * @throws ProtectedActionException when the records are of different types, already linked, in the trash, or
     *                                  the group already has a record in that language (in the trash too)
     */
    public function handle(AdminUser $actor, Entry $entry, Entry $joining): void
    {
        Gate::forUser($actor)->authorize('update', $entry);
        Gate::forUser($actor)->authorize('update', $joining);

        if ($entry->type !== $joining->type || $entry->entry_group_id === $joining->entry_group_id || $entry->trashed() || $joining->trashed()) {
            throw ProtectedActionException::because('hata::content.link.invalid');
        }

        try {
            DB::transaction(fn () => $this->link($entry, $joining));
        } catch (UniqueConstraintViolationException) {
            throw ProtectedActionException::because('hata::content.link.overlap');
        }
    }

    /**
     * Locks the records of both groups in id order (so two links never wait on each other) and decides from what
     * the lock shows, not from the records the caller loaded.
     */
    private function link(Entry $entry, Entry $joining): void
    {
        $rows = Entry::withTrashed()
            ->whereIn('entry_group_id', [$entry->entry_group_id, $joining->entry_group_id])
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'entry_group_id', 'locale', 'deleted_at']);

        $mine = $rows->firstWhere('id', $entry->id);
        $theirs = $rows->firstWhere('id', $joining->id);

        // Either was linked, unlinked, moved to another language or trashed meanwhile.
        if ($mine === null || $theirs === null || $mine->trashed() || $theirs->trashed()
            || $mine->entry_group_id !== $entry->entry_group_id || $theirs->entry_group_id !== $joining->entry_group_id) {
            throw ProtectedActionException::because('hata::content.link.invalid');
        }

        if ($rows->where('entry_group_id', $mine->entry_group_id)->contains('locale', $theirs->locale)) {
            throw ProtectedActionException::because('hata::content.link.overlap');
        }

        $left = $theirs->entry_group_id;

        // Not through the model: linking is not an edit, so `updated_at` stays. Both groups' `updated_at` move instead
        // (the sitemap's alternates changed).
        Entry::withTrashed()->whereKey($theirs->id)->toBase()->update(['entry_group_id' => $mine->entry_group_id]);
        EntryGroup::query()->whereKey([$mine->entry_group_id, $left])->toBase()->update(['updated_at' => now()]);

        // The record now carries its new group's shared values: where one of them is searched, its index follows.
        if (array_filter($entry->type()->searchableFields(), fn ($field): bool => $field->isShared) !== []) {
            Entry::withTrashed()->with('group')->find($theirs->id)?->refreshSearchIndex();
        }

        // Only a group that is really empty goes (the foreign key would take a record added meanwhile with it).
        EntryGroup::deleteEmptied([$left]);
    }
}
