<?php

namespace Hata\Actions\Users;

use Hata\Contracts\HataUser;
use Hata\Models\SignUp;
use Hata\Security\ConfirmationLetter;
use Hata\Security\GuestLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A user changes their own email on a page of the site's. The caller has validated the address and asked for the current
 * password (`Hata\Rules\CurrentPassword`): a password reset goes to that address.
 */
final class ChangeOwnEmail
{
    public function __construct(private readonly GuestLimits $limits, private readonly ConfirmationLetter $letter) {}

    /**
     * The new address is not confirmed until its link is followed. Over the limit of letters it is stored without one, and
     * the person asks later.
     */
    public function handle(HataUser $user, string $email, Request $request): void
    {
        $email = Str::lower(trim($email));

        if ($email === Str::lower((string) $user->email)) {
            return;
        }

        self::forget($user);
        $user->forceFill(['email' => $email])->save();

        if ($this->limits->confirmation($request, $user) === null) {
            $this->letter->send($user);
        }
    }

    /**
     * Before another address is stored: it is not confirmed. That the old one was stays known, so the account is not taken
     * for one that never confirmed any.
     */
    public static function forget(HataUser $user): void
    {
        if ($user->hasConfirmedEmail()) {
            SignUp::confirmed($user);
        }

        $user->forceFill(['email_verified_at' => null]);
    }
}
