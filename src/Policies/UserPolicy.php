<?php

namespace Hata\Policies;

use Hata\Contracts\HataUser;

/**
 * Permission checks for managing users. Protection rules that also bind super admins
 * (rules 2–5) live in Hata\Support\Permissions\AccessRules and are enforced by the actions.
 */
class UserPolicy
{
    public function viewAny(HataUser $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(HataUser $actor, HataUser $user): bool
    {
        return $actor->can('users.view');
    }

    public function create(HataUser $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(HataUser $actor, HataUser $user): bool
    {
        return $actor->can('users.edit');
    }

    public function delete(HataUser $actor, HataUser $user): bool
    {
        return $actor->can('users.delete');
    }
}
