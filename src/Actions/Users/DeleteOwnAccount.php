<?php

namespace Hata\Actions\Users;

use Hata\Actions\Resources\DeleteRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resources;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A user deletes their own account (the Profile page, which has asked for the password): no permission is needed, the
 * rest is the admin's delete of a user, with `UserResource`'s hooks, so the last super admin stays.
 */
class DeleteOwnAccount
{
    public function __construct(private DeleteRecord $deleteRecord, private Resources $resources) {}

    /**
     * @throws ProtectedActionException for the last super admin, or when other records still refer to the user
     */
    public function handle(HataUser $user): void
    {
        // a copy: signing out afterwards writes to the signed-in user's own object
        $record = $user instanceof Model ? $user->fresh() : throw new LogicException('The user ['.$user::class.'] is not an Eloquent model.');

        if ($record !== null) {
            $this->deleteRecord->perform($user, $this->resources->get('users'), $record);
        }
    }
}
