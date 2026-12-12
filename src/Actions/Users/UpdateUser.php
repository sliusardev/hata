<?php

namespace Hata\Actions\Users;

use Closure;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resources;
use Hata\Support\Permissions\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Updates a user from code: the configured `UserResource`'s form through `SaveRecord`, the admin page's save path,
 * validated as the form is (its required fields too). An empty `password` keeps the stored one; `roles` left out
 * keeps the roles.
 */
class UpdateUser
{
    public function __construct(
        private AccessRules $rules,
        private SaveRecord $saveRecord,
        private SyncUserRoles $syncUserRoles,
        private Resources $resources,
    ) {}

    /**
     * @param  array<string, mixed>  $data  the form's values: `name`, `email`, `locale`, `password` (null or empty: unchanged), `roles` (role ids; left out: unchanged), and a subclass's own fields
     * @param  (Closure(HataUser): void)|null  $alsoSave  Called with the saved user inside the transaction, after the roles are synced; whatever it throws rolls everything back as a `FormCardFailed`.
     *
     * @throws AuthorizationException when the actor may not edit users
     * @throws ProtectedActionException when the user is a super admin and the actor is not, or a role may not change
     * @throws ValidationException
     * @throws FormCardFailed when `$alsoSave` throws
     */
    public function handle(HataUser $actor, HataUser $user, array $data, ?Closure $alsoSave = null): HataUser
    {
        Gate::forUser($actor)->authorize('update', $user);

        if ($denial = $this->rules->userUpdateDenial($actor, $user)) {
            throw ProtectedActionException::because($denial);
        }

        $data['password_confirmation'] ??= $data['password'] ?? null;

        // a role change the rules refuse is refused by name (the form would keep a disabled option as it is)
        if (is_array($data['roles'] ?? null)) {
            $this->syncUserRoles->check($actor, $user, array_values(array_map(intval(...), $data['roles'])));
        }

        if (! $user instanceof Model) {
            throw new LogicException('The user ['.$user::class.'] is not an Eloquent model.');
        }

        $user = $this->saveRecord->handle($actor, $this->resources->get('users'), $user, $data, CreateUser::cards($alsoSave));

        return $user instanceof HataUser ? $user : throw new LogicException('The users resource saved a ['.$user::class.'], not a HataUser.');
    }
}
