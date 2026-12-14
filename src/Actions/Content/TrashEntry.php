<?php

namespace Hata\Actions\Content;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Entry;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TrashEntry
{
    /**
     * As the content form's Delete (the row action `delete` on `content.*`): refused with the type's
     * `deletionDenial()` (the chosen home page), and says how many records went.
     *
     * @throws ProtectedActionException with the type's denial
     */
    public function __invoke(Model $record, HataUser $actor, ListContext $context): string
    {
        if (! $record instanceof Entry) {
            throw new AuthorizationException;
        }

        $denial = $context->resource?->deletionDenial($record, $actor);

        if ($denial !== null) {
            throw new ProtectedActionException($denial);
        }

        $count = $this->handle($actor, $record);

        return $count > 1 ? trans_choice('hata::content.list.trash.done_with_children', $count) : (string) __('hata::content.list.trash.done');
    }

    /**
     * Moves the record and its live descendants to the trash with one shared `deleted_at`, so RestoreEntry can
     * tell what was trashed together. One query whatever the number of descendants. Paths stay as they are (and
     * stay taken) while the records are in the trash.
     *
     * @return int How many records were trashed; 0 when the record already was.
     */
    public function handle(HataUser $actor, Entry $entry): int
    {
        Gate::forUser($actor)->authorize('delete', $entry);

        if ($entry->trashed()) {
            return 0;
        }

        // Stored to the second, so the in-memory value matches the column RestoreEntry compares with.
        $now = now()->startOfSecond();

        $count = DB::transaction(fn (): int => Entry::query()
            ->where('type', $entry->type)
            ->where('locale', $entry->locale)
            ->where(fn (Builder $query) => $query->whereKey($entry->getKey())->orWhere('path', 'like', $entry->path.'/%'))
            ->update(['deleted_at' => $now]));

        $entry->setAttribute('deleted_at', $now);
        $entry->syncOriginalAttribute('deleted_at');

        return $count;
    }
}
