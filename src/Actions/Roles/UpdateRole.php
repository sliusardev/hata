<?php

namespace Hata\Actions\Roles;

use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Hata\Resources\Resources;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Updates a role from code: the configured `RoleResource`'s form through `SaveRecord`, the admin page's save path.
 * A system role keeps its label (its name is translated); a custom role keeps it when none is given.
 */
class UpdateRole
{
    public function __construct(
        private AccessRules $rules,
        private SaveRecord $saveRecord,
        private SyncRolePermissions $syncRolePermissions,
        private Resources $resources,
    ) {}

    /**
     * @param  array{label?: string|null, permissions: list<string>}  $data  the form's values
     *
     * @throws AuthorizationException when the actor may not edit roles
     * @throws ProtectedActionException for the super-admin role (rule 1) or a permission the actor may not grant (rule 5)
     * @throws ValidationException
     */
    public function handle(HataUser $actor, Role $role, array $data): Role
    {
        Gate::forUser($actor)->authorize('update', $role);

        if ($denial = $this->rules->roleUpdateDenial($role)) {
            throw ProtectedActionException::because($denial);
        }

        $this->syncRolePermissions->check($actor, $role, $data['permissions']);

        if (! filled($data['label'] ?? null)) {
            $data['label'] = $role->label;
        }

        $saved = $this->saveRecord->handle($actor, $this->resources->get('roles'), $role, $data);

        return $saved instanceof Role ? $saved->load('permissions') : throw new LogicException('The roles resource saved a ['.$saved::class.'], not a Role.');
    }
}
