<?php

namespace Hata\Policies;

use Hata\Contracts\HataUser;
use Hata\Models\Entry;

/**
 * Each check is the type's own permission, `"{type}.{action}"`. Opening the list and a record also passes with
 * `edit` or `create` (as decision 31 does for roles), so neither is a dead end without `view`. Publishing,
 * restoring and previewing need `edit`; trashing and deleting for good need `delete`.
 */
class EntryPolicy
{
    public function viewAny(HataUser $actor, string $type): bool
    {
        return $actor->canAny(["{$type}.view", "{$type}.edit", "{$type}.create"]);
    }

    public function view(HataUser $actor, Entry $entry): bool
    {
        return $this->viewAny($actor, $entry->type);
    }

    public function create(HataUser $actor, string $type): bool
    {
        return $actor->can("{$type}.create");
    }

    public function update(HataUser $actor, Entry $entry): bool
    {
        return $actor->can("{$entry->type}.edit");
    }

    public function delete(HataUser $actor, Entry $entry): bool
    {
        return $actor->can("{$entry->type}.delete");
    }

    public function restore(HataUser $actor, Entry $entry): bool
    {
        return $actor->can("{$entry->type}.edit");
    }

    public function forceDelete(HataUser $actor, Entry $entry): bool
    {
        return $actor->can("{$entry->type}.delete");
    }

    /**
     * Opening a draft or scheduled record at its address.
     */
    public function preview(HataUser $actor, Entry $entry): bool
    {
        return $actor->can("{$entry->type}.edit");
    }
}
