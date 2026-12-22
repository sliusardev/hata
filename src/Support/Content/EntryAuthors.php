<?php

namespace Hata\Support\Content;

use Hata\Contracts\HataUser;
use Hata\Resources\Resource;
use Hata\Support\Permissions\UsersWithPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * The users who may be a record's author: those who may create the type (directly or through a role), and
 * super admins (`UsersWithPermission`).
 */
final class EntryAuthors
{
    /**
     * @return Builder<Authenticatable&HataUser>
     */
    public static function query(Resource $type): Builder
    {
        return UsersWithPermission::query($type->permission('create'));
    }

    /**
     * @return array<int, string> id => name, by name
     */
    public static function options(Resource $type): array
    {
        return self::query($type)->orderBy('name')->pluck('name', 'id')->all();
    }
}
