<?php

namespace Hata\Actions\Fortify;

use Hata\Concerns\PasswordValidationRules;
use Hata\Contracts\HataUser;
use Hata\Security\UnconfirmedAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password. An account whose email was never known to be the user's may have been
     * made by a stranger, who would keep their passkeys, and lock the address's owner out with their two-factor: both go.
     * Not for staff, whose email may be unconfirmed for years: a mailbox in the wrong hands must not take their two-factor off.
     *
     * @param  array<string, string>  $input
     */
    public function reset(HataUser $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        DB::transaction(function () use ($user, $input): void {
            if (! $user->hasConfirmedEmail() && ! UnconfirmedAccounts::isStaff($user)) {
                $user->passkeys()->delete();
                $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
            }

            $user->forceFill(['password' => $input['password']])->save();
        });
    }
}
