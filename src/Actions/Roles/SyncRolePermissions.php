<?php

namespace Hata\Actions\Roles;

use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Hata\Support\Permissions\AccessRules;
use Hata\Support\Permissions\PermissionRegistry;
use InvalidArgumentException;

/**
 * Replace the permissions of a role, enforcing the protection rules.
 *
 * Callers authorize the surrounding operation (roles.create or roles.edit): `RoleResource` saves its permission
 * matrix through here. A permission the actor may not grant is refused on the form field `permissions`.
 */
class SyncRolePermissions
{
    public function __construct(
        private AccessRules $rules,
        private PermissionRegistry $registry,
    ) {}

    /**
     * @param  list<string>  $permissions  Validated permission names.
     *
     * @throws ProtectedActionException
     */
    public function handle(HataUser $actor, Role $role, array $permissions): Role
    {
        if ($denial = $this->rules->roleUpdateDenial($role)) {
            throw ProtectedActionException::because($denial);
        }

        $target = array_values(array_unique($permissions));

        if ($unknown = array_diff($target, $this->registry->all())) {
            throw new InvalidArgumentException('Unknown permissions: '.implode(', ', $unknown));
        }

        $this->check($actor, $role, $target);

        $role->syncPermissions($target);
        // the users' permissions changed: what the rules remembered of them is stale
        $this->rules->forget();

        return $role->load('permissions');
    }

    /**
     * Rule 5 without saving: every permission the role would gain (a role not created yet gains them all) is one the
     * actor may grant. The actions `CreateRole` and `UpdateRole` ask it first, so a permission is refused by name where
     * the form keeps a disabled option as it is stored.
     *
     * @param  list<string>  $permissions
     *
     * @throws ProtectedActionException on the field `permissions`
     */
    public function check(HataUser $actor, ?Role $role, array $permissions): void
    {
        $current = $role === null ? [] : $role->permissions()->pluck('name')->all();

        foreach (array_diff(array_values(array_unique($permissions)), $current) as $added) {
            if (! $this->rules->canGrantPermission($actor, $added)) {
                throw ProtectedActionException::because('hata::roles.errors.cannot_grant_permission', [
                    'permission' => $this->registry->permissionLabel($added),
                ], 'permissions');
            }
        }
    }
}
