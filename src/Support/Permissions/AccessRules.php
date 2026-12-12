<?php

namespace Hata\Support\Permissions;

use Hata\Contracts\HataUser;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Models\Permission;

/**
 * The protection rules for users, roles and permissions.
 *
 * Actions enforce these rules (they apply to super admins too, unlike Gate checks, which
 * super admins always pass). The interface uses the same methods to hide or disable controls.
 */
class AccessRules
{
    /**
     * The count of super admins, once a list asked for it (`superAdminCount()`); the instance is scoped to the request.
     */
    private ?int $superAdmins = null;

    /**
     * Whether each role may be assigned by the actor, by role id, once asked for (`canAssignRoleId()`), per actor.
     *
     * @var array<int|string, array<int, bool>>
     */
    private array $assignable = [];

    /**
     * Whether the actor may assign the role to a user, or remove it from one.
     *
     * Only super admins handle the super-admin role (rule 2). Everyone else may only assign
     * roles whose permissions they all have themselves (rule 5).
     */
    public function canAssignRole(HataUser $actor, Role $role): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($role->isSuperAdmin()) {
            return false;
        }

        return $role->permissions->pluck('name')
            ->diff($this->permissionNamesOf($actor))
            ->isEmpty();
    }

    /**
     * Whether the actor may add the permission to a role (rule 5).
     */
    public function canGrantPermission(HataUser $actor, string $permission): bool
    {
        return $actor->isSuperAdmin() || in_array($permission, $this->permissionNamesOf($actor), true);
    }

    /**
     * Whether the user is the only remaining super admin (rule 3).
     */
    public function isLastSuperAdmin(HataUser $user): bool
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        return $this->superAdmins()->whereKeyNot($user->getKey())->doesntExist();
    }

    /**
     * How many super admins there are, for userDeletionDenial() in a list: counted once per request (the instance is
     * scoped), so a list's rows cost no query each; `forget()` drops it after a change.
     */
    public function superAdminCount(): int
    {
        return $this->superAdmins ??= $this->superAdmins()->count();
    }

    /**
     * Whether the actor may assign the role of this id (`canAssignRole()`), for a form that asks per option: the roles
     * with their permissions read once per actor and request (two queries), whatever the number of options.
     */
    public function canAssignRoleId(HataUser $actor, int|string $roleId): bool
    {
        return $this->assignableRoles($actor)[(int) $roleId] ?? false;
    }

    /**
     * The ids of the roles the actor may not assign (`canAssignRole()`), read as `canAssignRoleId()` reads them.
     *
     * @return list<int>
     */
    public function unassignableRoleIds(HataUser $actor): array
    {
        return array_keys(array_filter($this->assignableRoles($actor), fn (bool $allowed): bool => ! $allowed));
    }

    /**
     * @return array<int, bool>
     */
    private function assignableRoles(HataUser $actor): array
    {
        $key = $actor->getKey();

        if (! is_int($key) && ! is_string($key)) {
            return [];
        }

        return $this->assignable[$key] ??= Role::with('permissions')->get()
            ->mapWithKeys(fn (Role $role): array => [(int) $role->getKey() => $this->canAssignRole($actor, $role)])
            ->all();
    }

    /**
     * Forgets what the instance remembered (the super admins' count, the assignable roles): called after users or
     * their roles change in the request.
     */
    public function forget(): void
    {
        $this->superAdmins = null;
        $this->assignable = [];
    }

    /**
     * The translation key explaining why the actor may not edit the user, or null when allowed.
     *
     * Only super admins edit super admins: changing their email or password would let
     * anyone else take over the account (follows from rule 2).
     */
    public function userUpdateDenial(HataUser $actor, HataUser $user): ?string
    {
        return $user->isSuperAdmin() && ! $actor->isSuperAdmin()
            ? 'hata::users.errors.cannot_manage_super_admin'
            : null;
    }

    /**
     * The translation key explaining why the actor may not delete the user, or null when allowed.
     *
     * A list that asks for many users passes $superAdminCount (counted once), so the "last super admin" rule
     * costs no query per row; without it the rule asks the database.
     */
    public function userDeletionDenial(HataUser $actor, HataUser $user, ?int $superAdminCount = null): ?string
    {
        $isLastSuperAdmin = $superAdminCount === null
            ? $this->isLastSuperAdmin($user)
            : $user->isSuperAdmin() && $superAdminCount <= 1;

        return match (true) {
            $actor->getKey() === $user->getKey() => 'hata::users.errors.cannot_delete_self',
            $isLastSuperAdmin => 'hata::users.errors.cannot_delete_last_super_admin',
            $user->isSuperAdmin() && ! $actor->isSuperAdmin() => 'hata::users.errors.cannot_manage_super_admin',
            default => null,
        };
    }

    /**
     * The translation key explaining why the role's name and permissions cannot be changed,
     * or null when they can (rule 1: the super-admin role is fixed).
     */
    public function roleUpdateDenial(Role $role): ?string
    {
        return $role->isSuperAdmin() ? 'hata::roles.errors.super_admin_locked' : null;
    }

    /**
     * The translation key explaining why the role cannot be deleted, or null when it can.
     *
     * Rule 1: never super-admin. Rule 6: never a system role. Rule 7: never a role in use.
     */
    public function roleDeletionDenial(Role $role): ?string
    {
        return match (true) {
            $role->isSuperAdmin() => 'hata::roles.errors.super_admin_locked',
            $role->is_system => 'hata::roles.errors.cannot_delete_system',
            $role->users()->exists() => 'hata::roles.errors.cannot_delete_in_use',
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function permissionNamesOf(HataUser $user): array
    {
        return $user->getAllPermissions()->map(fn (Permission $permission): string => $permission->name)->all();
    }

    /**
     * The super admins, by their role (as spatie's `role()` scope, which static analysis cannot see on the host's
     * model).
     *
     * @return Builder<Authenticatable&HataUser>
     */
    private function superAdmins(): Builder
    {
        return Hata::userModel()::query()->whereHas('roles', fn (Builder $roles) => $roles->where('name', SystemRole::SuperAdmin->value));
    }
}
