<?php

namespace Hata\Support\Permissions;

use Hata\Contracts\HataUser;
use Hata\Enums\SystemRole;
use Hata\Hata;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * The users who hold a permission: their own, through a role, or as super admins. The super-admin check by role name
 * mirrors `Gate::before`.
 */
final class UsersWithPermission
{
    /**
     * @return Builder<Authenticatable&HataUser>
     */
    public static function query(string $permission): Builder
    {
        $named = fn (Builder $query) => $query->where('name', $permission);

        return Hata::userModel()::query()->where(fn (Builder $query) => $query
            ->whereHas('permissions', $named)
            ->orWhereHas('roles', fn (Builder $roles) => $roles
                ->where('name', SystemRole::SuperAdmin->value)
                ->orWhereHas('permissions', $named)));
    }
}
