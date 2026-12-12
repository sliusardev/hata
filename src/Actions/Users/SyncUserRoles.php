<?php

namespace Hata\Actions\Users;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Support\Facades\DB;

/**
 * Replace the roles of a user, enforcing the protection rules; a refusal names the form field `roles`, so a resource
 * form shows it there.
 *
 * Callers authorize the surrounding operation (users.create or users.edit): `UserResource` saves its roles field
 * through here.
 */
class SyncUserRoles
{
    public function __construct(private AccessRules $rules) {}

    /**
     * @param  list<int>  $roleIds  Validated ids of existing roles.
     *
     * @throws ProtectedActionException
     */
    public function handle(HataUser $actor, HataUser $user, array $roleIds): HataUser
    {
        if (! $this->check($actor, $user, $roleIds)) {
            return $user;
        }

        $targetIds = array_values(array_unique(array_map('intval', $roleIds)));

        DB::transaction(fn () => $user->syncRoles(Role::whereKey($targetIds)->get()));
        $this->rules->forget();

        $user->load('roles');

        return $user;
    }

    /**
     * Applies the rules to giving the user (null: a user not created yet) these roles, without saving: whether any
     * role changes. The actions `CreateUser` and `UpdateUser` ask it first, so a role the actor may not give is
     * refused by name, where the form keeps a disabled option as it is stored.
     *
     * @param  list<int>  $roleIds  Validated ids of existing roles.
     *
     * @throws ProtectedActionException
     */
    public function check(HataUser $actor, ?HataUser $user, array $roleIds): bool
    {
        $currentIds = $user === null ? [] : $user->roles()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $targetIds = array_values(array_unique(array_map('intval', $roleIds)));

        $addedIds = array_values(array_diff($targetIds, $currentIds));
        $removedIds = array_values(array_diff($currentIds, $targetIds));

        if ($addedIds === [] && $removedIds === []) {
            return false;
        }

        if ($user !== null && $actor->getKey() === $user->getKey()) {
            throw ProtectedActionException::because('hata::users.errors.cannot_change_own_roles', field: 'roles');
        }

        $changedRoles = Role::with('permissions')->whereKey([...$addedIds, ...$removedIds])->get();

        foreach ($changedRoles as $role) {
            // inside a save's transaction the super admins' rows are locked first, so two removals cannot both pass
            if ($user !== null && in_array($role->id, $removedIds, true) && $role->isSuperAdmin() && $this->rules->isLastSuperAdminLocked($user)) {
                throw ProtectedActionException::because('hata::users.errors.cannot_remove_last_super_admin', field: 'roles');
            }

            if ($role->isSuperAdmin() && ! $actor->isSuperAdmin()) {
                throw ProtectedActionException::because('hata::users.errors.cannot_manage_super_admin', field: 'roles');
            }

            // rule 5 both ways: a role the actor could not give is not taken away by them either
            if (! $this->rules->canAssignRole($actor, $role)) {
                $added = in_array($role->id, $addedIds, true);

                throw ProtectedActionException::because($added ? 'hata::users.errors.cannot_assign_role' : 'hata::users.errors.cannot_remove_role', ['role' => $role->displayName()], 'roles');
            }
        }

        return true;
    }
}
