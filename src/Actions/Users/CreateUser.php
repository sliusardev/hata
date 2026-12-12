<?php

namespace Hata\Actions\Users;

use Closure;
use Hata\Actions\Resources\SaveRecord;
use Hata\Contracts\HataUser;
use Hata\Exceptions\FormCardFailed;
use Hata\Exceptions\ProtectedActionException;
use Hata\Resources\Resources;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Creates a user from code (a site's command, a module): the configured `UserResource`'s form through `SaveRecord`,
 * the same single save path as the admin page, so a site's subclass's fields and the protection rules apply.
 */
class CreateUser
{
    public function __construct(private SaveRecord $saveRecord, private SyncUserRoles $syncUserRoles, private Resources $resources) {}

    /**
     * @param  array<string, mixed>  $data  the form's values: `name`, `email`, `password`, `locale`, `roles` (role ids), `email_verified` (bool), and a subclass's own fields
     * @param  (Closure(HataUser): void)|null  $alsoSave  Called with the saved user inside the transaction, after the roles are synced; whatever it throws rolls everything back as a `FormCardFailed`.
     *
     * @throws AuthorizationException when the actor may not create users
     * @throws ProtectedActionException when a role may not be assigned
     * @throws ValidationException
     * @throws FormCardFailed when `$alsoSave` throws
     */
    public function handle(HataUser $actor, array $data, ?Closure $alsoSave = null): HataUser
    {
        $resource = $this->resources->get('users');

        if (array_key_exists('email_verified', $data)) {
            $data['email_verified_at'] = (bool) $data['email_verified'];
            unset($data['email_verified']);
        }

        $data['password_confirmation'] ??= $data['password'] ?? null;

        // a role the actor may not give is refused by name (the form would keep it unchecked)
        if (is_array($data['roles'] ?? null)) {
            $this->syncUserRoles->check($actor, null, array_values(array_map(intval(...), $data['roles'])));
        }

        $user = $this->saveRecord->handle($actor, $resource, null, $data, self::cards($alsoSave));

        return $user instanceof HataUser ? $user : throw new LogicException('The users resource saved a ['.$user::class.'], not a HataUser.');
    }

    /**
     * `$alsoSave` as `SaveRecord` calls it, with the saved model.
     *
     * @param  (Closure(HataUser): void)|null  $alsoSave
     * @return (Closure(Model): void)|null
     */
    public static function cards(?Closure $alsoSave): ?Closure
    {
        return $alsoSave === null ? null : function (Model $user) use ($alsoSave): void {
            if ($user instanceof HataUser) {
                $alsoSave($user);
            }
        };
    }
}
