<?php

namespace Hata\Actions\Roles;

use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Models\Role;
use Hata\Resources\Resources;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Creates a role from code (a site's command, a module): the configured `RoleResource`'s form through `SaveRecord`,
 * the admin page's save path, so the form's rules and the protection rules apply.
 */
class CreateRole
{
    public function __construct(
        private SaveRecord $saveRecord,
        private SyncRolePermissions $syncRolePermissions,
        private Resources $resources,
    ) {}

    /**
     * @param  array{label: string, name?: string|null, permissions?: list<string>}  $data  the form's values; an empty `name` is made from the label
     *
     * @throws AuthorizationException when the actor may not create roles
     * @throws ProtectedActionException when a permission may not be granted (rule 5)
     * @throws ValidationException
     */
    public function handle(HataUser $actor, array $data): Role
    {
        // a permission the actor may not grant is refused by name (the form would keep it unchecked)
        $this->syncRolePermissions->check($actor, null, $data['permissions'] ?? []);

        $role = $this->saveRecord->handle($actor, $this->resources->get('roles'), null, $data);

        return $role instanceof Role ? $role->load('permissions') : throw new LogicException('The roles resource saved a ['.$role::class.'], not a Role.');
    }
}
