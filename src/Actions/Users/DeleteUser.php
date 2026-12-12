<?php

namespace Hata\Actions\Users;

use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resources;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Deletes a user from code: the configured `UserResource` through `DeleteRecord`, the admin's delete path, after
 * saying which rule refuses it (not yourself, not the last super admin, a super admin only by a super admin).
 */
class DeleteUser
{
    public function __construct(
        private AccessRules $rules,
        private DeleteRecord $deleteRecord,
        private Resources $resources,
    ) {}

    /**
     * @throws AuthorizationException when the actor may not delete users
     * @throws ProtectedActionException
     */
    public function handle(HataUser $actor, HataUser $user): void
    {
        Gate::forUser($actor)->authorize('delete', $user);

        if ($denial = $this->rules->userDeletionDenial($actor, $user)) {
            throw ProtectedActionException::because($denial);
        }

        if (! $user instanceof Model) {
            throw new LogicException('The user ['.$user::class.'] is not an Eloquent model.');
        }

        $this->deleteRecord->handle($actor, $this->resources->get('users'), $user);
    }
}
