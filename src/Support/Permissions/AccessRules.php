<?php

namespace Hata\Support\Permissions;

use Hata\Contracts\HataUser;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Hata\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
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
     * Each actor's permission names, once asked for (`permissionNamesOf()`), by the actor's key.
     *
     * @var array<int|string, list<string>>
     */
    private array $names = [];

    /**
     * The permissions each actor may grant, as a set, once asked for (`grantableSet()`), by the actor's key.
     *
     * @var array<int|string, array<string, true>>
     */
    private array $grantable = [];

    /**
     * Whether each user is stronger than each actor, once asked for (`isStrongerThan()`), by `actor|user` keys.
     *
     * @var array<string, bool>
     */
    private array $stronger = [];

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
     * The registered permissions the actor may add to a role (rule 5): every one for a super admin, else those the
     * actor holds. The actor's names are read once per request.
     *
     * @return list<string>
     */
    public function grantablePermissions(HataUser $actor): array
    {
        $all = app(PermissionRegistry::class)->all();

        return $actor->isSuperAdmin() ? $all : array_values(array_intersect($all, $this->permissionNamesOf($actor)));
    }

    /**
     * `grantablePermissions()` as a set `name => true`, worked out once per actor and request: a form that asks per
     * option looks each one up.
     *
     * @return array<string, true>
     */
    public function grantableSet(HataUser $actor): array
    {
        $key = $actor->getKey();
        $set = fn (): array => array_fill_keys($this->grantablePermissions($actor), true);

        if (! is_int($key) && ! is_string($key)) {
            return $set();
        }

        return $this->grantable[$key] ??= $set();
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
     * Rule 3 as a delete or a role removal must ask it, inside its transaction: locks the super-admin role's rows of
     * users (the pivot `model_has_roles`) first, so two such changes run one after the other, then says from the locked
     * rows whether the user is the only super admin. One query; the second change waits for the first to commit and
     * then reads the rows as the first left them, so the last super admin is never removed by two changes at once. On
     * SQLite, which has no row locks, the database's single writer gives the same order. A user model with
     * `SoftDeletes` leaves its trashed holders out, as `superAdminCount()` does (its query has the trait's scope): one
     * more query, only then.
     */
    public function isLastSuperAdminLocked(HataUser $user): bool
    {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');
        $pivot = is_array($tables) && is_string($tables['model_has_roles'] ?? null) ? $tables['model_has_roles'] : 'model_has_roles';
        $modelKey = is_array($columns) && is_string($columns['model_morph_key'] ?? null) ? $columns['model_morph_key'] : 'model_id';
        $roleKey = is_array($columns) && is_string($columns['role_pivot_key'] ?? null) ? $columns['role_pivot_key'] : 'role_id';
        $model = Hata::userModel();

        $holders = DB::table($pivot)
            ->where('model_type', (new $model)->getMorphClass())
            ->whereIn($roleKey, Role::query()->select('id')->where('name', SystemRole::SuperAdmin->value))
            ->lockForUpdate()
            ->pluck($modelKey)
            ->map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '')
            ->all();

        if ($holders !== [] && in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $holders = $model::query()->whereKey($holders)->pluck((new $model)->getKeyName())
                ->map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '')
                ->all();
        }

        $key = $user->getKey();
        $own = is_scalar($key) ? (string) $key : '';

        return in_array($own, $holders, true) && array_diff($holders, [$own]) === [];
    }

    /**
     * Whether the user holds a permission the actor does not (the user's permissions, directly and through roles, are
     * not a subset of the actor's), or is a super admin the actor is not: such a user is only viewed by the actor
     * (`userUpdateDenial()`, `userDeletionDenial()`). Never for a super-admin actor. Reads the user's loaded
     * `permissions` and `roles.permissions` (the users list eager loads them, so no query per row) and the actor's
     * names once per request; the answer is remembered per actor and user for the request (a row's Edit, View and
     * Delete ask it more than once).
     */
    public function isStrongerThan(HataUser $actor, HataUser $user): bool
    {
        if ($actor->isSuperAdmin()) {
            return false;
        }

        $actorKey = $actor->getKey();
        $userKey = $user->getKey();

        if ((! is_int($actorKey) && ! is_string($actorKey)) || (! is_int($userKey) && ! is_string($userKey))) {
            return $this->holdsMoreThan($actor, $user);
        }

        return $this->stronger["{$actorKey}|{$userKey}"] ??= $this->holdsMoreThan($actor, $user);
    }

    /**
     * Whether the user is a super admin or holds a permission the actor does not.
     */
    private function holdsMoreThan(HataUser $actor, HataUser $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $own = array_flip($this->permissionNamesOf($actor));

        foreach ($user->getAllPermissions() as $permission) {
            if (! isset($own[$permission->name])) {
                return true;
            }
        }

        return false;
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
     * Forgets what the instance remembered (the super admins' count, the assignable roles, the permission names, the
     * grantable sets, who is stronger): called after users, their roles or the roles' permissions change in the
     * request.
     */
    public function forget(): void
    {
        $this->superAdmins = null;
        $this->assignable = [];
        $this->names = [];
        $this->grantable = [];
        $this->stronger = [];
    }

    /**
     * The translation key explaining why the actor may not edit the user, or null when allowed.
     *
     * Only super admins edit super admins: changing their email or password would let
     * anyone else take over the account (follows from rule 2). Likewise nobody else edits a user
     * stronger than themselves (`isStrongerThan()`, rule 8): the user's page opens for viewing only.
     */
    public function userUpdateDenial(HataUser $actor, HataUser $user): ?string
    {
        return match (true) {
            $actor->isSuperAdmin() => null,
            $user->isSuperAdmin() => 'hata::users.errors.cannot_manage_super_admin',
            $this->isStrongerThan($actor, $user) => 'hata::users.errors.cannot_manage_stronger',
            default => null,
        };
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
            $this->isStrongerThan($actor, $user) => 'hata::users.errors.cannot_manage_stronger',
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
        $key = $user->getKey();
        $names = fn (): array => array_values($user->getAllPermissions()->map(fn (Permission $permission): string => $permission->name)->all());

        if (! is_int($key) && ! is_string($key)) {
            return $names();
        }

        return $this->names[$key] ??= $names();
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
