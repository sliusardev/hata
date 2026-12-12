<?php

namespace Hata\Actions\Roles;

use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Hata\Resources\Resources;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Deletes a role from code: the configured `RoleResource` through `DeleteRecord`, the admin's delete path, after
 * saying which rule refuses it (rule 1: never super-admin, 6: never a system role, 7: never a role in use).
 */
class DeleteRole
{
    public function __construct(
        private AccessRules $rules,
        private DeleteRecord $deleteRecord,
        private Resources $resources,
    ) {}

    /**
     * @throws AuthorizationException when the actor may not delete roles
     * @throws ProtectedActionException
     */
    public function handle(HataUser $actor, Role $role): void
    {
        Gate::forUser($actor)->authorize('delete', $role);

        if ($denial = $this->rules->roleDeletionDenial($role)) {
            throw ProtectedActionException::because($denial, ['users' => trans_choice('hata::users.count', $role->users()->count())]);
        }

        $this->deleteRecord->handle($actor, $this->resources->get('roles'), $role);
    }
}
